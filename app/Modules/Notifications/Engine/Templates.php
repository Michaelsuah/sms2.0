<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Stores\NotificationStore;

/**
 * Template resolution (§12.2 "Template resolution"; §22 school-configurable templates). A school store uses the school's
 * wording when it has one (notification_templates), otherwise the platform default from the catalog; the platform store
 * always uses the catalog default. Placeholders are {name}; a placeholder with no value is left out, never shown raw.
 */
final class Templates
{
    /** @var array<string, array{0: string|null, 1: string}|null> per request, per type and channel */
    private array $cache = [];

    /** @return array{0: string|null, 1: string}|null [subject, body] */
    public function for(NotificationStore $store, string $type, Channel $channel): ?array
    {
        $cacheKey = $store->key().'|'.($store->tenantId() ?? '').'|'.$type.'|'.$channel->value;
        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }
        $template = null;
        if ($store->key() === 'school' && NotificationTypes::configurable($type)) {
            $row = NotificationTemplate::query()->where('type_key', $type)->where('channel', $channel->value)->first();
            $template = $row === null ? null : [$row->subject, $row->body];
        }

        return $this->cache[$cacheKey] = $template ?? NotificationTypes::template($type, $channel);
    }

    /** @param array<string, scalar|null> $values */
    public function render(string $text, array $values): string
    {
        $rendered = (string) preg_replace_callback('/\{([a-z_]{1,40})\}/', fn (array $m) => array_key_exists($m[1], $values) ? (string) $values[$m[1]] : '', $text);

        return trim((string) preg_replace('/[ \t]{2,}/', ' ', $rendered));
    }

    /**
     * Placeholders in $text that the type does not offer (refused when a school saves a template).
     *
     * @return list<string>
     */
    public function unknownPlaceholders(string $type, string $text): array
    {
        preg_match_all('/\{([a-z_]{1,40})\}/', $text, $m);

        return array_values(array_diff(array_unique($m[1]), NotificationTypes::placeholders($type)));
    }

    public function forget(): void
    {
        $this->cache = [];
    }
}
