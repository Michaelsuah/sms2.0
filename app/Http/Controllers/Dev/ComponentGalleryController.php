<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dev;

use App\Modules\Dashboard\Setup\SetupItems;
use App\Modules\Dashboard\Widgets\DefaultWidgets;
use App\View\Components\Alt\Icon;
use App\View\Shell\Shell;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * /dev/components (Prompt 09 task 9): every x-alt component on one page, for visual review and the Playwright
 * snapshot, axe and keyboard tests. Registered ONLY in the local and testing environments (routes/web.php; the
 * Playwright stack runs as "testing"), never in staging or production. Fictional data only.
 */
final class ComponentGalleryController
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function __invoke(): View
    {
        abort_unless(self::enabled(), 404);

        // One example validation message, so the gallery shows a field in its error state.
        ViewFacade::share('errors', (new ViewErrorBag)->put('default', new MessageBag(['demo_error' => ['Enter the phone number with 10 digits, for example 0770 123 456.']])));

        $steps = array_map(fn ($item) => [
            'key' => $item->key, 'title' => $item->title, 'description' => $item->description,
            'done' => in_array($item->key, ['school_profile', 'academic_structure'], true), 'url' => null, 'availableLater' => true, 'canAct' => true,
        ], SetupItems::all());

        return view('dev.components', [
            'shell' => new Shell('school', 'school', 'Component gallery', 'Demo Administrator', url('/dev/components'), [
                ['label' => 'Home', 'url' => '#', 'icon' => 'house', 'active' => false],
                ['label' => 'Component gallery', 'url' => url('/dev/components'), 'icon' => 'layout-dashboard', 'active' => true],
                ['label' => 'Students', 'url' => '#', 'icon' => 'users', 'active' => false],
                ['label' => 'Finance', 'url' => '#', 'icon' => 'wallet', 'active' => false],
            ], '#', '#', null),
            'steps' => $steps,
            'progress' => ['done' => 2, 'total' => count($steps), 'percent' => intdiv(200, count($steps))],
            'next' => $steps[2],
            'paginator' => new LengthAwarePaginator(range(1, 10), 240, 10, 3, ['path' => url('/dev/components')]),
            'placeholder' => collect(DefaultWidgets::all())->first(fn ($w) => $w->isPlaceholder()),
            'icons' => Icon::available(),
        ]);
    }
}
