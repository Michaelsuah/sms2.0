<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\LocationValidator;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use App\Modules\Onboarding\Provisioning\ProvisionSchoolJob;
use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\RegistryStatus;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileObject;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The onboarding workflow (Prompt 12 tasks 1–4, §8.5 Figure 6, GEO-04, PLT-02, AC1):
 *
 *   Draft (platform staff, or a public application: Prompt 33) → Submitted (complete profile) → Approved or Rejected
 *   (onboarding.approve, never by the creator or submitter: D12-1) → Provisioning (tenant.provision; the queue runs
 *   ProvisionSchool) → Provisioned.
 *
 * Nothing creates a tenant except provisioning an Approved record. Every step is authorized here (not only on the
 * route), audited in the platform log, and announced to the applicant contact through OnboardingNotifier.
 */
final class OnboardingService
{
    /** Fields of the onboarding form (photos are attached separately). */
    public const FIELDS = ['school_name', 'county_id', 'district_id', 'category_id', 'level_ids', 'address', 'latitude', 'longitude', 'location_method', 'location_accuracy_m',
        'estimated_enrolment', 'operating_currency', 'plan_key', 'principal_name', 'principal_phone', 'principal_email',
        'admin_name', 'admin_email', 'admin_phone'];

    /** Largest accepted photo (bytes) and its formats. */
    public const PHOTO_MAX_BYTES = 2 * 1024 * 1024;

    public const PHOTO_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(
        private readonly OnboardingAuthority $authority,
        private readonly AuditLogger $audit,
        private readonly OnboardingNotifier $notifier,
        private readonly FileStore $files,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(CentralUser $actor, array $data): OnboardingRecord
    {
        $this->authority->require($actor, OnboardingAuthority::MANAGE);
        $clean = $this->validate($data, complete: false);

        $record = new OnboardingRecord;
        $record->forceFill([...$clean, 'reference' => OnboardingRecord::newReference(), 'status' => OnboardingStatus::Draft,
            'source' => 'platform', 'created_by' => $actor->id, 'editor_ids' => [$actor->id]])->save();
        $this->audit->record('onboarding.created', $record, after: ['reference' => $record->reference, 'school_name' => $record->school_name, 'source' => 'platform'],
            actor: AuditActor::fromUser($actor));

        return $record;
    }

    /**
     * A public onboarding application (§15.7, Prompt 33 builds the public form with its rate limits and bot
     * protection). It only ever creates a Draft: an application never creates a tenant (AC1, PLT-02).
     *
     * @param  array<string, mixed>  $data
     */
    public function createFromApplication(array $data): OnboardingRecord
    {
        $clean = $this->validate($data, complete: false);

        $record = new OnboardingRecord;
        $record->forceFill([...$clean, 'reference' => OnboardingRecord::newReference(), 'status' => OnboardingStatus::Draft, 'source' => 'application'])->save();
        $this->audit->record('onboarding.application_received', $record, after: ['reference' => $record->reference, 'source' => 'application'], actor: AuditActor::anonymous());
        $this->notify($record, OnboardingNotifier::RECEIVED);

        return $record;
    }

    /** @param array<string, mixed> $data */
    public function update(CentralUser $actor, OnboardingRecord $record, array $data): OnboardingRecord
    {
        $this->authority->require($actor, OnboardingAuthority::MANAGE);
        $clean = $this->validate($data, complete: false);

        return $this->locked($record, function (OnboardingRecord $fresh) use ($actor, $clean) {
            if (! $fresh->status->editable()) {
                throw new OnboardingRefused('Only a draft can be changed. This record is "'.$fresh->status->label().'".');
            }
            $changed = array_keys(array_diff_assoc(array_map(fn ($v) => json_encode($v), $clean), array_map(fn ($v) => json_encode($v), $fresh->only(array_keys($clean)))));
            $fresh->forceFill($clean);
            $fresh->addEditor($actor->id);
            $fresh->save();
            // Field names only: values may be personal data (the audit log is not a copy of the record).
            $this->audit->record('onboarding.updated', $fresh, after: ['fields' => $changed], actor: AuditActor::fromUser($actor));

            return $fresh;
        });
    }

    /** Draft → Submitted. The whole §8.5 profile must be complete and valid. */
    public function submit(CentralUser $actor, OnboardingRecord $record): OnboardingRecord
    {
        $this->authority->require($actor, OnboardingAuthority::MANAGE);

        $record = $this->locked($record, function (OnboardingRecord $fresh) use ($actor) {
            if ($fresh->status !== OnboardingStatus::Draft) {
                throw new OnboardingRefused('Only a draft can be sent for approval.');
            }
            $this->validate($fresh->only(self::FIELDS), complete: true);
            $fresh->forceFill(['status' => OnboardingStatus::Submitted, 'submitted_by' => $actor->id, 'submitted_at' => CarbonImmutable::now('UTC')])->save();
            $this->audit->record('onboarding.submitted', $fresh, before: ['status' => 'draft'], after: ['status' => 'submitted'], actor: AuditActor::fromUser($actor));

            return $fresh;
        });
        $this->notify($record, OnboardingNotifier::UNDER_REVIEW);

        return $record;
    }

    /** Submitted → Approved, by a different person (D12-1). Approval does not provision: that is a separate act. */
    public function approve(CentralUser $actor, OnboardingRecord $record, ?string $note = null): OnboardingRecord
    {
        $this->authority->require($actor, OnboardingAuthority::APPROVE);

        $record = $this->locked($record, function (OnboardingRecord $fresh) use ($actor, $note) {
            $this->assertDecidable($fresh, $actor);
            $this->validate($fresh->only(self::FIELDS), complete: true);
            $fresh->forceFill(['status' => OnboardingStatus::Approved, 'decided_by' => $actor->id, 'decided_at' => CarbonImmutable::now('UTC'),
                'decision_reason' => $this->optionalText($note)])->save();
            $this->audit->record('onboarding.approved', $fresh, before: ['status' => 'submitted'], after: ['status' => 'approved'], reason: $this->optionalText($note), actor: AuditActor::fromUser($actor));

            return $fresh;
        });
        $this->notify($record, OnboardingNotifier::APPROVED);

        return $record;
    }

    public function reject(CentralUser $actor, OnboardingRecord $record, string $reason): OnboardingRecord
    {
        $this->authority->require($actor, OnboardingAuthority::APPROVE);
        $reason = $this->reason($reason);

        $record = $this->locked($record, function (OnboardingRecord $fresh) use ($actor, $reason) {
            $this->assertDecidable($fresh, $actor);
            $fresh->forceFill(['status' => OnboardingStatus::Rejected, 'decided_by' => $actor->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $this->audit->record('onboarding.rejected', $fresh, before: ['status' => 'submitted'], after: ['status' => 'rejected'], reason: $reason, actor: AuditActor::fromUser($actor));

            return $fresh;
        });
        $this->notify($record, OnboardingNotifier::DECLINED);

        return $record;
    }

    /**
     * Approved → Provisioning, and resumes a stopped run (AC2, task 4). The web request only records the start and
     * queues the job: provisioning never runs in a web request (D5-2).
     */
    public function startProvisioning(CentralUser $actor, OnboardingRecord $record): ProvisioningRun
    {
        $this->authority->require($actor, OnboardingAuthority::PROVISION);

        $run = $this->locked($record, function (OnboardingRecord $fresh) use ($actor) {
            $run = $fresh->run()->first();
            // A run that stopped is resumable; so is one still marked queued/running long after the lock expired (a worker
            // died without its failed() hook, code review C12-1).
            $stale = $run !== null && in_array($run->status, [ProvisioningRun::QUEUED, ProvisioningRun::RUNNING], true)
                && $run->updated_at->lt(CarbonImmutable::now('UTC')->subSeconds(ProvisionSchool::LOCK_SECONDS));
            $resume = $fresh->status === OnboardingStatus::Provisioning && ($run?->status === ProvisioningRun::FAILED || $stale);
            if ($fresh->status !== OnboardingStatus::Approved && ! $resume) {
                throw new OnboardingRefused(match ($fresh->status) {
                    OnboardingStatus::Draft, OnboardingStatus::Submitted => 'This record is not approved yet. A school is set up only after another administrator approves it.',
                    OnboardingStatus::Rejected => 'This record was rejected. It cannot be set up.',
                    OnboardingStatus::Provisioned => 'This school is already set up.',
                    default => 'Set-up is already running for this school.',
                });
            }

            if ($run === null) {
                $run = new ProvisioningRun;
                $run->forceFill(['onboarding_record_id' => $fresh->id]);
                app(ProvisionSchool::class)->createSteps($run);
            }
            $run->forceFill(['status' => ProvisioningRun::QUEUED, 'started_by' => $actor->id, 'last_error' => null])->save();
            $fresh->forceFill(['status' => OnboardingStatus::Provisioning])->save();
            $this->audit->record($resume ? 'onboarding.provisioning_resumed' : 'onboarding.provisioning_started', $fresh, after: ['run' => $run->id], actor: AuditActor::fromUser($actor));

            return $run;
        });

        DB::connection('central')->afterCommit(fn () => ProvisionSchoolJob::dispatch($run->id));

        return $run;
    }

    /** Attaches the optional Principal or school photo (§8.5: platform file storage, restricted access). */
    public function attachPhoto(CentralUser $actor, OnboardingRecord $record, string $kind, string $contents, string $extension): FileObject
    {
        $this->authority->require($actor, OnboardingAuthority::MANAGE);
        if (! in_array($kind, ['principal', 'school'], true)) {
            throw new OnboardingRefused('Unknown photo.');
        }
        $extension = strtolower($extension);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (! isset(self::PHOTO_TYPES[$extension]) || $mime !== self::PHOTO_TYPES[$extension] || strlen($contents) > self::PHOTO_MAX_BYTES || $contents === '') {
            throw new OnboardingRefused('Choose a JPG, PNG or WebP photo of at most 2 MB.');
        }

        return $this->locked($record, function (OnboardingRecord $fresh) use ($actor, $kind, $contents, $extension) {
            if (! $fresh->status->editable()) {
                throw new OnboardingRefused('Only a draft can be changed.');
            }
            /** @var FileObject $file */
            $file = $this->files->put($contents, new StoredFile('onboarding', $extension, OnboardingAuthority::CONTACTS, 'platform_admin', 'onboarding_record', $fresh->id), by: $actor, platformFile: true);
            $fresh->forceFill([$kind.'_photo_file_id' => $file->id]);
            $fresh->addEditor($actor->id);
            $fresh->save();
            $this->audit->record('onboarding.photo_attached', $fresh, after: ['photo' => $kind], actor: AuditActor::fromUser($actor));

            return $file;
        });
    }

    /**
     * Q-026 safe default: schools and open records with a similar name in the same district are a WARNING, never a
     * block (Figure 6 "duplicate school check").
     *
     * @return list<string>
     */
    public function similarSchools(OnboardingRecord $record): array
    {
        if ($record->district_id === null || trim($record->school_name) === '') {
            return [];
        }

        $mine = $this->normalise($record->school_name);
        $names = DB::connection('central')->table('schools as s')
            ->joinSub(CurrentDistrict::asOf(CarbonImmutable::now('UTC')), 'cur', 'cur.school_id', '=', 's.id')
            ->where('cur.district_id', $record->district_id)->get(['s.code', 's.name'])
            ->map(fn ($s) => ['label' => "registered school {$s->code} {$s->name}", 'name' => (string) $s->name]);
        $open = OnboardingRecord::query()->where('district_id', $record->district_id)->whereKeyNot($record->id)
            ->whereNotIn('status', [OnboardingStatus::Rejected->value, OnboardingStatus::Provisioned->value])->get(['reference', 'school_name'])
            ->map(fn ($r) => ['label' => "onboarding record {$r->reference} {$r->school_name}", 'name' => $r->school_name]);

        return $names->concat($open)->filter(function (array $other) use ($mine) {
            $theirs = $this->normalise($other['name']);

            return $theirs === $mine || levenshtein($theirs, $mine) <= max(2, intdiv(strlen($mine), 6)) || similar_text($theirs, $mine) >= 0.85 * max(strlen($mine), 1);
        })->pluck('label')->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function validate(array $data, bool $complete): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value) === '' ? null : trim((string) preg_replace('/\s+/u', ' ', $value));
            }
        }
        $required = $complete ? 'required' : 'nullable';

        $validator = Validator::make($data, [
            'school_name' => ['required', 'string', 'max:160'],
            'county_id' => [$required, 'string', Rule::exists('central.counties', 'id')->where('status', RegistryStatus::Active->value)],
            'district_id' => [$required, 'string', Rule::exists('central.districts', 'id')->where('status', RegistryStatus::Active->value)],
            'category_id' => [$required, 'string', Rule::exists('central.school_categories', 'id')->where('is_active', true)],
            'level_ids' => [$required, 'array', $complete ? 'min:1' : 'min:0'],
            'level_ids.*' => ['string', 'distinct', Rule::exists('central.school_levels', 'id')->where('is_active', true)],
            'address' => [$required, 'string', 'max:255'],
            // §8.5 "coordinates validated to plausible ranges"; captured as Pending, verified in Prompt 14.
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            // Prompt 14 (§8.8.2): how the coordinates were taken; the full check (format, (0, 0), boundary) runs below.
            'location_method' => ['nullable', Rule::in(['device', 'pin', 'manual'])],
            'location_accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'estimated_enrolment' => [$required, 'integer', 'min:1', 'max:100000'],
            'operating_currency' => [$required, Rule::in(['LRD', 'USD'])],
            'plan_key' => ['nullable', 'string', Rule::exists('central.plans', 'key')->where('is_active', true)],
            'principal_name' => [$required, 'string', 'max:160'],
            'principal_phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]{6,32}$/', $complete ? 'required_without:principal_email' : 'nullable'],
            'principal_email' => ['nullable', 'email:rfc', 'max:191'],
            'admin_name' => [$required, 'string', 'max:160'],
            'admin_email' => [$required, 'email:rfc', 'max:191'],
            'admin_phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]{6,32}$/'],
        ], [
            'district_id.exists' => 'Choose an active district of the chosen county.',
            'county_id.exists' => 'Choose an active county.',
            'level_ids.min' => 'Choose at least one level.',
            'principal_phone.required_without' => 'Give the Principal\'s phone number or email address.',
        ], [
            'school_name' => 'school name', 'county_id' => 'county', 'district_id' => 'district', 'category_id' => 'category', 'level_ids' => 'levels',
            'estimated_enrolment' => 'estimated enrolment', 'operating_currency' => 'operating currency', 'plan_key' => 'plan',
            'principal_name' => 'Principal\'s name', 'principal_phone' => 'Principal\'s phone', 'principal_email' => 'Principal\'s email',
            'admin_name' => 'administrator\'s name', 'admin_email' => 'administrator\'s email', 'admin_phone' => 'administrator\'s phone',
        ]);

        $validator->after(function ($v) use ($data) {
            if (! empty($data['district_id']) && ! empty($data['county_id'])
                && ! District::query()->whereKey($data['district_id'])->where('county_id', $data['county_id'])->exists()) {
                $v->errors()->add('district_id', 'The district must belong to the chosen county.');
            }
            // Prompt 14 (§8.8.2, MAP-01): the same coordinate check as every later capture. Warnings are not shown here;
            // they travel with the first capture to the verifier.
            if (! in_array($data['latitude'] ?? null, ['', null], true) && ! $v->errors()->has('latitude') && ! $v->errors()->has('longitude')) {
                $check = app(LocationValidator::class)->check(new LocationInput((string) $data['latitude'], (string) ($data['longitude'] ?? ''), CaptureMethod::Manual), null);
                foreach ($check->errors as $field => $message) {
                    $v->errors()->add($field, $message);
                }
            }
        });

        $clean = $validator->validate();
        foreach (['principal_email', 'admin_email'] as $email) {
            if (isset($clean[$email])) {
                $clean[$email] = mb_strtolower((string) $clean[$email]);
            }
        }
        if (array_key_exists('level_ids', $clean)) {
            $clean['level_ids'] = array_values(array_unique((array) ($clean['level_ids'] ?? [])));
        }

        return $clean;
    }

    /** @return array{counties: array<string, string>, districts: array<string, string>, categories: array<string, string>, levels: array<string, string>, plans: array<string, string>} */
    public function options(?string $countyId): array
    {
        return [
            'counties' => County::query()->where('status', RegistryStatus::Active->value)->orderBy('code')->get()->mapWithKeys(fn (County $c) => [$c->id => $c->label()])->all(),
            'districts' => $countyId === null || $countyId === '' ? [] : District::query()->where('county_id', $countyId)->where('status', RegistryStatus::Active->value)
                ->orderBy('code')->get()->mapWithKeys(fn (District $d) => [$d->id => $d->label()])->all(),
            'categories' => SchoolCategory::options(),
            'levels' => SchoolLevel::options(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('name')->pluck('name', 'key')->all(),
        ];
    }

    private function assertDecidable(OnboardingRecord $record, CentralUser $actor): void
    {
        if ($record->status !== OnboardingStatus::Submitted) {
            throw new OnboardingRefused('Only a record waiting for approval can be approved or rejected.');
        }
        // D12-1 (IMPL-REC, Q-123): nobody who prepared, changed or submitted the record decides it (S12-2).
        if ($record->preparedBy($actor->id)) {
            throw new OnboardingRefused('You prepared or submitted this record, so another administrator must decide it.');
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(OnboardingRecord): T  $work
     * @return T
     */
    private function locked(OnboardingRecord $record, \Closure $work): mixed
    {
        return DB::connection('central')->transaction(function () use ($record, $work) {
            $fresh = OnboardingRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $result = $work($fresh);
            $record->setRawAttributes($fresh->getAttributes(), true);

            return $result;
        });
    }

    private function notify(OnboardingRecord $record, string $event): void
    {
        // A notice never blocks or undoes the onboarding action (NOT-01).
        try {
            $this->notifier->statusChanged($record, $event);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Give a reason of 5 to 500 characters. It is kept with the record.']);
        }

        return $reason;
    }

    private function optionalText(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, 500);
    }

    private function normalise(string $name): string
    {
        $name = mb_strtolower($name);
        $name = (string) preg_replace('/\b(the|school|academy|institute|high|junior|senior|elementary|primary|of|and)\b/u', ' ', $name);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $name));
    }
}
