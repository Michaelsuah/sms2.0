<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\School;

use App\Modules\Notifications\Actions\SchoolSmsCredits;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The school's SMS credits (§12.5 school view; SMS-04, D-31): balance, the emergency allowance this term, usage by
 * module, user and date, allocation history, and the low-balance alert level. The school cannot change its balance.
 */
#[Layout('platform-admin::layout')]
#[Title('SMS credits')]
final class SmsCreditsPage extends Component
{
    use SchoolPage;

    public string $by = 'module';

    public string $from = '';

    public string $to = '';

    public string $threshold = '';

    public function mount(): void
    {
        $this->from = CarbonImmutable::now('Africa/Monrovia')->subDays(30)->toDateString();
        $this->to = CarbonImmutable::now('Africa/Monrovia')->toDateString();
        $current = app(SchoolSmsCredits::class)->summary()['threshold'];
        $this->threshold = $current === null ? '' : (string) $current;
    }

    protected function featureKey(): string
    {
        return 'sms';
    }

    protected function authorizeComponent(): bool
    {
        return app(SchoolSmsCredits::class)->canView(auth('school')->user());
    }

    public function saveThreshold(): void
    {
        $value = trim($this->threshold);
        if ($value !== '' && preg_match('/^\d{1,7}$/', $value) !== 1) {
            $this->addError('threshold', 'Enter a whole number of credits, or leave it empty for no alert.');

            return;
        }
        $this->attempt(fn () => app(SchoolSmsCredits::class)->setLowBalanceThreshold($this->user(), $value === '' ? null : (int) $value),
            $value === '' ? 'The low-balance alert is off.' : "You will be told when your balance falls to {$value} credits.");
    }

    public function render(): View
    {
        $credits = app(SchoolSmsCredits::class);
        $tz = 'Africa/Monrovia';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $this->from, $tz) : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $this->to, $tz) : null;

        return view('notifications::school.credits', [
            'summary' => $credits->summary(),
            'usage' => $credits->usage(in_array($this->by, ['module', 'user', 'date'], true) ? $this->by : 'module',
                ($from ?? CarbonImmutable::now($tz)->subDays(30))->utc(), ($to ?? CarbonImmutable::now($tz))->utc()),
            'history' => $credits->allocationHistory(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
