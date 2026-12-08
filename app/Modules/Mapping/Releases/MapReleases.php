<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Releases;

use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Models\MapRelease;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Base-map releases (D-62, §8.8.3, MAP-02, AC3). A release is a directory storage/maps/<version>/ prepared OFF-SERVER
 * (infra/maps/README.md) with a RELEASE.json manifest that lists every file with its SHA-256 and size, the source,
 * date, tool, attribution, licence notes and backup requirement. Registering verifies every checksum and refuses
 * unlisted files; activating verifies again, retires the previous release (kept as the rollback target) and points
 * storage/maps/active at the release. The tile container mounts storage/maps/active read-only; the operator recreates
 * it after activation (docs/runbooks/maps.md). Tiles are never generated here.
 *
 * Gates: a production release cannot be registered while EV-12 is open (§8.8.3 "must be confirmed as complete,
 * compatible, licensed ... before adoption"); a development release cannot be activated in production.
 */
final class MapReleases
{
    public const MANIFEST = 'RELEASE.json';

    private const REQUIRED = ['version', 'environment', 'source', 'source_date', 'tool', 'attribution', 'licence_notes', 'backup_requirement', 'files'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function root(): string
    {
        return rtrim((string) (config('alt.mapping.tiles.releases_path') ?: storage_path('maps')), '/');
    }

    public function register(string $version, ?string $byUserId = null): MapRelease
    {
        $this->validVersion($version);
        if (MapRelease::query()->where('version', $version)->exists()) {
            throw new LocationRefused("Release {$version} is already registered.");
        }
        [$manifest, $manifestHash, $size] = $this->verify($version);
        // §8.8.3: the dataset "must be confirmed as complete, compatible, licensed for the intended use, and
        // production-suitable before adoption (EXTERNAL VALIDATION REQUIRED)" = EV-12. Until then production runs without
        // a base map: the list view and typed coordinates (§8.8.4). Open question Q-135 asks whether an internal-only
        // production release may be adopted earlier (risk register interim "Internal map and list view only").
        if ($manifest['environment'] === 'production' && ! (bool) config('alt.mapping.public.ev12_closed')) {
            throw new LocationRefused('A production map release can be registered only after EV-12 (map dataset and asset licences) is closed.');
        }

        $release = new MapRelease;
        $release->forceFill([
            'version' => $version, 'environment' => $manifest['environment'], 'source' => mb_substr((string) $manifest['source'], 0, 255),
            'source_date' => CarbonImmutable::parse((string) $manifest['source_date'])->toDateString(), 'tool' => mb_substr((string) $manifest['tool'], 0, 255),
            'size_bytes' => $size, 'sha256' => $manifestHash, 'files' => $manifest['files'], 'attribution' => mb_substr((string) $manifest['attribution'], 0, 500),
            'licence_notes' => (string) $manifest['licence_notes'], 'backup_requirement' => mb_substr((string) $manifest['backup_requirement'], 0, 500),
            'status' => 'registered', 'registered_by' => $byUserId, 'registered_at' => CarbonImmutable::now('UTC'),
        ])->save();
        $this->audit->record('mapping.release.registered', $release, after: ['version' => $version, 'environment' => $release->environment, 'sha256' => $manifestHash, 'size_bytes' => $size],
            actor: AuditActor::system('Console'));

        return $release;
    }

    public function activate(string $version): MapRelease
    {
        $this->validVersion($version);
        $release = MapRelease::query()->where('version', $version)->first() ?? throw new LocationRefused("Release {$version} is not registered.");
        if ($release->environment === 'development' && app()->environment('production')) {
            throw new LocationRefused('A development map release is never activated in production.');
        }
        [, $manifestHash] = $this->verify($version);
        if (! hash_equals($release->sha256, $manifestHash)) {
            throw new LocationRefused("The files of release {$version} changed after it was registered.");
        }

        // D-62: the registry and storage/maps/active change together. The link is switched atomically (rename) as the last
        // step inside the transaction; if the commit then fails, the previous target is put back.
        $previousTarget = is_link($this->root().'/active') ? (string) readlink($this->root().'/active') : null;
        $switched = false;
        try {
            $release = DB::connection('central')->transaction(function () use ($release, &$switched) {
                $previous = MapRelease::query()->where('status', 'active')->lockForUpdate()->first();
                if ($previous !== null && $previous->id !== $release->id) {
                    $previous->forceFill(['status' => 'retired', 'retired_at' => CarbonImmutable::now('UTC')])->save();
                }
                $release->forceFill(['status' => 'active', 'activated_at' => CarbonImmutable::now('UTC'),
                    'previous_version' => $previous?->id !== $release->id ? $previous?->version : $release->previous_version])->save();
                $this->audit->record('mapping.release.activated', $release, after: ['version' => $release->version, 'previous_version' => $release->previous_version],
                    actor: AuditActor::system('Console'));
                $this->pointActiveAt($release->version);
                $switched = true;

                return $release;
            });
        } catch (\Throwable $e) {
            if ($switched && $previousTarget !== null) {
                $this->pointActiveAt($previousTarget);
            }

            throw $e;
        }

        return $release;
    }

    /**
     * Checks every file listed in the manifest and refuses unlisted ones.
     *
     * @return array{0: array<string, mixed>, 1: string, 2: int} manifest, SHA-256 of the manifest, total size
     */
    public function verify(string $version): array
    {
        $dir = $this->root().'/'.$version;
        $path = $dir.'/'.self::MANIFEST;
        if (! is_file($path)) {
            throw new LocationRefused("No {$this->manifestName()} in storage/maps/{$version}.");
        }
        $raw = (string) file_get_contents($path);
        $manifest = json_decode($raw, true);
        if (! is_array($manifest) || array_diff(self::REQUIRED, array_keys($manifest)) !== [] || ! is_array($manifest['files']) || $manifest['files'] === []) {
            throw new LocationRefused('The release manifest is incomplete: it needs '.implode(', ', self::REQUIRED).'.');
        }
        if ($manifest['version'] !== $version || ! in_array($manifest['environment'], ['development', 'production'], true)) {
            throw new LocationRefused('The manifest version must match the directory name, and the environment must be development or production.');
        }

        $size = 0;
        foreach ($manifest['files'] as $file => $meta) {
            if (! is_string($file) || ! $this->safePath($file) || ! is_array($meta) || ! isset($meta['sha256'], $meta['size'])) {
                throw new LocationRefused('The manifest lists a file with a bad path or without sha256 and size.');
            }
            $full = $dir.'/'.$file;
            if (is_link($full) || ! is_file($full) || filesize($full) !== (int) $meta['size'] || ! hash_equals((string) $meta['sha256'], (string) hash_file('sha256', $full))) {
                throw new LocationRefused("Checksum or size mismatch for {$file}.");
            }
            $size += (int) $meta['size'];
        }
        foreach ($this->filesIn($dir) as $file) {
            if ($file !== self::MANIFEST && ! array_key_exists($file, $manifest['files'])) {
                throw new LocationRefused("{$file} is not listed in the manifest.");
            }
        }

        return [$manifest, hash('sha256', $raw), $size];
    }

    /** @return list<string> relative paths */
    private function filesIn(string $dir): array
    {
        $out = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            // A release holds plain files and directories only: a link could point outside it, and the iterator would not
            // look inside a linked directory for unlisted files.
            if ($file instanceof \SplFileInfo && $file->isLink()) {
                throw new LocationRefused('The release contains a link ('.ltrim(substr($file->getPathname(), strlen($dir)), '/').'); a release holds plain files only.');
            }
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $out[] = ltrim(substr($file->getPathname(), strlen($dir)), '/');
            }
        }

        return $out;
    }

    /** Relative path of plain segments: no absolute path, no backslash, no empty, "." or ".." segment. */
    private function safePath(string $file): bool
    {
        if ($file === '' || str_starts_with($file, '/') || str_contains($file, '\\')) {
            return false;
        }
        foreach (explode('/', $file) as $segment) {
            if (in_array($segment, ['', '.', '..'], true) || preg_match('/^[A-Za-z0-9 ._,+-]+$/', $segment) !== 1) {
                return false;
            }
        }

        return true;
    }

    private function pointActiveAt(string $version): void
    {
        $link = $this->root().'/active';
        if (! is_link($link) && file_exists($link)) {
            throw new LocationRefused('storage/maps/active exists and is not a link; remove it, then activate again.');
        }
        // Atomic switch: a new link under a temporary name, renamed over the old one (no moment without a target).
        $tmp = $this->root().'/.active-'.bin2hex(random_bytes(6));
        if (! symlink($version, $tmp) || ! rename($tmp, $link)) {
            @unlink($tmp);
            throw new LocationRefused('storage/maps/active could not be switched to '.$version.'.');
        }
    }

    private function validVersion(string $version): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9.-]{2,63}$/', $version) !== 1) {
            throw new LocationRefused('A release version is 3 to 64 lower-case letters, digits, dots and dashes.');
        }
    }

    private function manifestName(): string
    {
        return self::MANIFEST;
    }
}
