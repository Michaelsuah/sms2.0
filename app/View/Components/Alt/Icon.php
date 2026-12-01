<?php

declare(strict_types=1);

namespace App\View\Components\Alt;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * <x-alt.icon name="school" /> — the one icon component (Prompt 09, §30.1, D-64: Lucide only).
 *
 * The SVG is inlined from resources/icons/lucide (copied from the pinned lucide-static package by `make icons`), so an
 * icon costs no JavaScript and no request. Icons are decorative by default (aria-hidden): meaning is always carried by
 * visible text next to them (§30.5 "consistent icon meanings with text labels"). Pass label="..." only for an icon
 * that stands alone; it then gets role="img" and an accessible name. An unknown name is a programming error.
 */
final class Icon extends Component
{
    /** @var array<string, string> name => inner SVG markup */
    private static array $cache = [];

    /** The icon's drawing elements (named $paths: a public method name would shadow a same-named view variable). */
    public string $paths;

    public function __construct(
        public string $name,
        public ?string $label = null,
        public string $size = '1.25em',
    ) {
        $this->paths = self::body($name);
    }

    public static function exists(string $name): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) === 1 && is_file(self::path($name));
    }

    /** @return list<string> */
    public static function available(): array
    {
        $names = array_map(fn (string $file) => basename($file, '.svg'), glob(resource_path('icons/lucide/*.svg')) ?: []);
        sort($names);

        return $names;
    }

    public static function body(string $name): string
    {
        if (isset(self::$cache[$name])) {
            return self::$cache[$name];
        }

        if (! self::exists($name)) {
            throw new InvalidArgumentException("Unknown icon [{$name}]. Add it to scripts/sync-lucide-icons.mjs and run make icons.");
        }

        $svg = (string) file_get_contents(self::path($name));

        // Keep only the drawing elements; the outer <svg> is rebuilt by the view with our attributes.
        if (preg_match('/<svg\b[^>]*>(.*)<\/svg>/s', $svg, $m) !== 1) {
            throw new InvalidArgumentException("Icon [{$name}] is not a valid SVG file.");
        }

        return self::$cache[$name] = trim((string) preg_replace('/\s+/', ' ', $m[1]));
    }

    public function render(): View
    {
        return view('components.alt.icon');
    }

    private static function path(string $name): string
    {
        return resource_path("icons/lucide/{$name}.svg");
    }
}
