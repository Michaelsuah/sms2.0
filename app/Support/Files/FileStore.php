<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * The only way to store and hand out files (ADR 0006, §10.11.4, §18.3 "secure file access", §29.A.6).
 *
 * - Bytes go to the private disk; metadata (owner, permissions key, SHA-256, size, MIME, lifecycle, retention
 *   class) goes to file_objects in the central DB (platform files) or the school DB (school files).
 * - School files need the resolved school of the request, and their path starts with that school's key.
 * - Downloads use signed temporary URLs (5 minutes by default, never longer than the configured maximum) that are
 *   bound to the file, the school (or "central") and the user they were issued to.
 * - The caller authorizes the user BEFORE asking for a URL. Prompt 07 adds the permission-key check at download.
 */
final class FileStore
{
    public const DOWNLOAD_ROUTE = 'files.download';

    public function __construct(
        private readonly FilesystemFactory $filesystems,
        private readonly Container $container,
    ) {}

    /**
     * Stores in the current context: the resolved school when there is one, otherwise the platform. A platform
     * file stored while a school is resolved must say so with $platformFile (§9.2.1: school files stay with the
     * school). An explicit $tenant must be the resolved school.
     */
    public function put(string $contents, StoredFile $file, ?TenantKey $tenant = null, ?Authenticatable $by = null, bool $platformFile = false): FileObject|TenantFileObject
    {
        if ($platformFile && $tenant !== null) {
            throw new LogicException('A file is either a platform file or a school file.');
        }
        $tenant = $platformFile ? null : ($tenant ?? $this->currentTenant());
        $this->assertTenant($tenant);

        $id = (string) Str::ulid();
        $now = Carbon::now('UTC');
        $path = StoragePath::for($tenant, $file->module, $file->extension, $id, $now);
        $diskName = (string) config('alt.files.disk');

        if (! $this->disk()->put($path, $contents)) {
            throw new RuntimeException('The file could not be stored.');
        }

        $model = $tenant === null ? new FileObject : new TenantFileObject;
        $model->forceFill([
            'id' => $id,
            'disk' => $diskName,
            'path' => $path,
            'module' => $file->module,
            'owner_type' => $file->ownerType,
            'owner_id' => $file->ownerId,
            'permissions_key' => $file->permissionsKey,
            'checksum_sha256' => hash('sha256', $contents),
            'size_bytes' => strlen($contents),
            'mime_type' => $this->detectMime($contents),
            'extension' => $file->extension,
            'lifecycle_state' => FileLifecycle::Active,
            'retention_class' => $file->retentionClass,
            'created_by' => $by === null ? null : (string) $by->getAuthIdentifier(),
        ]);

        try {
            $model->save();
        } catch (\Throwable $e) {
            $this->disk()->delete($path);
            throw $e;
        }

        return $model;
    }

    public function contents(FileObject|TenantFileObject $file): string
    {
        $this->assertTenant($this->tenantOf($file));
        $contents = $this->disk($file->disk)->get($file->path);

        if ($contents === null || ! hash_equals($file->checksum_sha256, hash('sha256', $contents))) {
            throw new RuntimeException('The stored file is missing or does not match its checksum.');
        }

        return $contents;
    }

    /**
     * A signed, expiring download link bound to this file, its school (or "central") and this user.
     */
    public function temporaryUrl(FileObject|TenantFileObject $file, Authenticatable $user, ?int $ttlSeconds = null): string
    {
        $tenant = $this->tenantOf($file);
        $this->assertTenant($tenant);

        $max = (int) config('alt.files.signed_url_max_ttl_seconds');
        $ttl = $ttlSeconds ?? (int) config('alt.files.signed_url_ttl_seconds');

        if ($ttl < 1 || $ttl > $max) {
            throw new InvalidArgumentException("A signed file link lasts between 1 and {$max} seconds.");
        }

        return URL::temporarySignedRoute(self::DOWNLOAD_ROUTE, Carbon::now()->addSeconds($ttl), [
            'scope' => $tenant->value ?? StoragePath::CENTRAL,
            'file' => $file->id,
            'user' => (string) $user->getAuthIdentifier(),
        ]);
    }

    public function tenantOf(FileObject|TenantFileObject $file): ?TenantKey
    {
        if ($file instanceof FileObject) {
            return null;
        }

        return new TenantKey(explode('/', $file->path, 2)[0]);
    }

    private function currentTenant(): ?TenantKey
    {
        return $this->container->make(CurrentTenant::class)->key();
    }

    private function assertTenant(?TenantKey $tenant): void
    {
        if ($tenant !== null && ! $tenant->equals($this->currentTenant())) {
            throw new LogicException('School files can only be used inside that school\'s resolved context.');
        }
    }

    private function disk(?string $name = null): Filesystem
    {
        $name ??= (string) config('alt.files.disk');

        // Private files never go to a disk that serves files publicly (§18.3).
        if ($name === 'public' || config("filesystems.disks.{$name}.visibility") === 'public' || config("filesystems.disks.{$name}.url") !== null) {
            throw new LogicException("The file disk {$name} is public; private files need a private disk.");
        }

        return $this->filesystems->disk($name);
    }

    private function detectMime(string $contents): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }
}
