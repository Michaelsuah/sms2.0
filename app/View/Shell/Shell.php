<?php

declare(strict_types=1);

namespace App\View\Shell;

/**
 * Everything the signed-in layout shows around a page (§30.2: sidebar, page title, profile and account controls,
 * domain switcher). Built by ShellComposer from the signed-in identity and the domain menu; the layout components
 * only display it (components never make authorization decisions, Prompt 09 §10).
 */
final readonly class Shell
{
    /**
     * @param  list<array{label: string, url: string, icon: string, active: bool}>  $menu
     * @param  array{label: string, url: string}|null  $switch
     */
    public function __construct(
        public string $domain,
        public string $menuDomain,
        public string $domainLabel,
        public string $userName,
        public string $homeUrl,
        public array $menu,
        public ?string $sessionsUrl,
        public ?string $logoutUrl,
        public ?array $switch,
    ) {}

    public static function guest(): self
    {
        return new self('public', 'public', 'AfroLandTech SMS', '', url('/'), [], null, null, null);
    }

    public function signedIn(): bool
    {
        return $this->logoutUrl !== null;
    }
}
