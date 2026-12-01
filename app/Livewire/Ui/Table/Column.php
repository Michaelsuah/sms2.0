<?php

declare(strict_types=1);

namespace App\Livewire\Ui\Table;

/**
 * One column of an x-alt data table. type: text | number | status. A status cell value is
 * ['status' => success|warning|danger|info|neutral, 'text' => '...'] and renders as a badge (text + icon, §30.5).
 * $primary marks the column used as the card title in the phone view.
 */
final readonly class Column
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $sortable = false,
        public string $type = 'text',
        public bool $primary = false,
    ) {}

    public static function text(string $key, string $label, bool $sortable = false, bool $primary = false): self
    {
        return new self($key, $label, $sortable, 'text', $primary);
    }

    public static function number(string $key, string $label, bool $sortable = false): self
    {
        return new self($key, $label, $sortable, 'number');
    }

    public static function status(string $key, string $label, bool $sortable = false): self
    {
        return new self($key, $label, $sortable, 'status');
    }
}
