<?php

declare(strict_types=1);

namespace App\Livewire\Ui;

/**
 * Raise a toast from a Livewire component (§30.4; Q-112 own Toastr-style toast). Use for routine saves, updates and
 * submissions only; irreversible actions are confirmed first with <x-alt.confirm>. Messages are plain text.
 */
trait Toasts
{
    protected function toast(string $type, string $message, string $title = ''): void
    {
        $type = in_array($type, ['success', 'info', 'warning', 'error'], true) ? $type : 'info';
        $this->dispatch('alt-toast', type: $type, message: $message, title: $title);
    }
}
