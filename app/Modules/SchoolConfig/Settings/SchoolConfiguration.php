<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Settings;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\PhotoSanitizer;
use App\Modules\SchoolConfig\SchoolConfigAuthority;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;

/**
 * The school's base configuration (§8.3 "school-level configuration (terminology, branding, academic structure)",
 * §15.1 tenant-side branding, §22 items "Branding: school logo, colors, name display", §10.6.2 operating currency;
 * PLT-04; Prompt 15 task 1). The official school name, code and location stay central and are changed only by request
 * (§8.5, Prompt 12); the display name here is how the school's own screens and documents show it.
 *
 * Rules (IMPL-REC, ADR 0020 §9): colours are #RRGGBB and the main colour must reach 4.5:1 contrast with white text
 * (§30.5); the logo is a PNG, JPEG or WebP image of at most 512 KB and 2000 × 2000 pixels (no SVG: it can carry
 * script); terminology overrides are limited to the listed words; the timezone is a valid identifier (display only:
 * every time is stored in UTC). Every change is audited with its previous and new value.
 */
final class SchoolConfiguration
{
    public const TERMS = [
        'student' => ['Student', 'What your school calls a learner (for example Student or Pupil)'],
        'guardian' => ['Parent/Guardian', 'What your school calls a learner\'s parent or guardian'],
        'class' => ['Class', 'What your school calls a class (for example Class or Grade)'],
        'class_sponsor' => ['Class Sponsor', 'What your school calls the teacher responsible for a class'],
    ];

    public const DEFAULT_TIMEZONE = 'Africa/Monrovia';

    public function __construct(
        private readonly SchoolConfigAuthority $authority,
        private readonly SchoolSettings $settings,
        private readonly AuditLogger $audit,
        private readonly FileStore $files,
        private readonly PhotoSanitizer $sanitizer,
    ) {}

    /** @return array{display_name: string, primary_colour: string, accent_colour: string, logo_file_id: string|null} */
    public function branding(): array
    {
        $b = $this->settings->get(SchoolSettings::BRANDING);

        return ['display_name' => (string) ($b['display_name'] ?? ''), 'primary_colour' => (string) ($b['primary_colour'] ?? '#14606c'),
            'accent_colour' => (string) ($b['accent_colour'] ?? '#b45309'), 'logo_file_id' => isset($b['logo_file_id']) ? (string) $b['logo_file_id'] : null];
    }

    public function timezone(): string
    {
        return (string) ($this->settings->get(SchoolSettings::TIMEZONE)['name'] ?? self::DEFAULT_TIMEZONE);
    }

    /** @return array<string, string> */
    public function terminology(): array
    {
        $stored = $this->settings->get(SchoolSettings::TERMINOLOGY);

        return array_map(fn (string $key) => (string) ($stored[$key] ?? self::TERMS[$key][0]), array_combine(array_keys(self::TERMS), array_keys(self::TERMS)));
    }

    public function operatingCurrency(): string
    {
        return (string) ($this->settings->get(SchoolSettings::CURRENCY)['operating'] ?? '');
    }

    /** @return array<string, string> field => message for every problem; empty when saved */
    public function saveBranding(?Identity $actor, string $displayName, string $primary, string $accent): array
    {
        $this->authority->require($actor, SchoolConfigAuthority::CONFIG);
        $displayName = trim(preg_replace('/\s+/', ' ', $displayName) ?? '');
        $errors = [];
        if (mb_strlen($displayName) > 80) {
            $errors['display_name'] = 'Use at most 80 characters.';
        }
        foreach (['primary_colour' => $primary, 'accent_colour' => $accent] as $field => $value) {
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
                $errors[$field] = 'Choose a colour (for example #14606C).';
            }
        }
        if (! isset($errors['primary_colour']) && self::contrastWithWhite($primary) < 4.5) {
            $errors['primary_colour'] = 'This colour is too light: white text on it would be hard to read. Choose a darker colour.';
        }
        if ($errors !== []) {
            return $errors;
        }

        $before = $this->branding();
        $after = [...$before, 'display_name' => $displayName, 'primary_colour' => strtolower($primary), 'accent_colour' => strtolower($accent)];
        $this->store(SchoolSettings::BRANDING, $before, $after, 'school.branding_changed');

        return [];
    }

    /** @return array<string, string> */
    public function saveLogo(?Identity $actor, string $contents, string $extension): array
    {
        $this->authority->require($actor, SchoolConfigAuthority::CONFIG);
        $extension = strtolower($extension) === 'jpeg' ? 'jpg' : strtolower($extension);
        $info = strlen($contents) <= 512 * 1024 ? @getimagesizefromstring($contents) : false;
        $allowed = ['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP];
        if ($info === false || ! isset($allowed[$extension]) || $info[2] !== $allowed[$extension] || $info[0] > 2000 || $info[1] > 2000 || $info[0] < 16 || $info[1] < 16) {
            return ['logo' => 'Use a PNG, JPEG or WebP picture of at most 512 KB and 2000 × 2000 pixels.'];
        }
        // Photo metadata (EXIF/XMP, possibly a GPS position) and anything appended after the picture are removed
        // before storage (security review S15-4): JPEG and PNG are re-encoded, WebP loses its metadata chunks.
        try {
            $contents = $this->sanitizer->clean($contents, $extension);
        } catch (LocationRefused) {
            return ['logo' => 'Use a PNG, JPEG or WebP picture of at most 512 KB and 2000 × 2000 pixels.'];
        }
        $file = $this->files->put($contents, new StoredFile('school-config', $extension, SchoolConfigAuthority::CONFIG[0], 'school_branding', 'school_branding', 'logo'), by: $actor);
        $before = $this->branding();
        $this->store(SchoolSettings::BRANDING, $before, [...$before, 'logo_file_id' => $file->id], 'school.logo_changed');

        return [];
    }

    /** @return array<string, string> */
    public function saveTimezone(?Identity $actor, string $timezone): array
    {
        $this->authority->require($actor, SchoolConfigAuthority::CONFIG);
        if (! in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            return ['timezone' => 'Choose a timezone from the list.'];
        }
        $this->store(SchoolSettings::TIMEZONE, ['name' => $this->timezone()], ['name' => $timezone], 'school.timezone_changed');

        return [];
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array<string, string>
     */
    public function saveTerminology(?Identity $actor, array $terms): array
    {
        $this->authority->require($actor, SchoolConfigAuthority::CONFIG);
        $clean = [];
        $errors = [];
        foreach (array_keys(self::TERMS) as $key) {
            $value = trim(preg_replace('/\s+/', ' ', (string) ($terms[$key] ?? '')) ?? '');
            if ($value === '' || mb_strlen($value) > 30 || preg_match('/[<>{}]/', $value) === 1) {
                $errors['terms.'.$key] = 'Use 1 to 30 characters.';
            }
            $clean[$key] = $value;
        }
        if ($errors !== []) {
            return $errors;
        }
        $this->store(SchoolSettings::TERMINOLOGY, $this->terminology(), $clean, 'school.terminology_changed');

        return [];
    }

    /** §10.6.2: LRD or USD at launch (platform-standard list); the school chooses its operating currency. */
    public function saveCurrency(?Identity $actor, string $currency): array
    {
        $this->authority->require($actor, SchoolConfigAuthority::CONFIG);
        $stored = $this->settings->get(SchoolSettings::CURRENCY);
        $supported = is_array($stored['supported'] ?? null) ? $stored['supported'] : ['LRD', 'USD'];
        if (! in_array($currency, $supported, true)) {
            return ['currency' => 'Choose LRD or USD.'];
        }
        $this->store(SchoolSettings::CURRENCY, $stored, [...$stored, 'operating' => $currency, 'supported' => $supported], 'school.currency_changed');

        return [];
    }

    /** WCAG relative-luminance contrast of white text on $hex. */
    public static function contrastWithWhite(string $hex): float
    {
        $channel = function (string $h): float {
            $c = hexdec($h) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $l = 0.2126 * $channel(substr($hex, 1, 2)) + 0.7152 * $channel(substr($hex, 3, 2)) + 0.0722 * $channel(substr($hex, 5, 2));

        return 1.05 / ($l + 0.05);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function store(string $key, array $before, array $after, string $action): void
    {
        if ($before == $after) {
            return;
        }
        $this->settings->put($key, $after);
        $this->audit->record($action, AuditSubject::of('school_setting', $key), before: $before, after: $after, domain: AuditDomain::School);
    }
}
