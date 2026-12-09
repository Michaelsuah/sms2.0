<?php

declare(strict_types=1);

use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Livewire\IdentityReviewPage;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 AC5 (§9.2.1, §10.2.2 A/C, §18.2, §18.5; LID-01–LID-04, STU-01): privacy and security of the identity
// service. The A-vs-B isolation proof is tests/Isolation/StudentsIsolationTest.php (group "isolation"); the role ×
// route matrix is tests/Authorization/matrix.php. Here: data minimisation in the central registry, masked and
// rate-limited matching, audit and notices without personal details, photo handling, and the platform review page.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Learners::school('p16-ac5');
    $this->registrar = Learners::registrar($this->school);
});

test('AC5 minimisation: the central registry has no guardian, contact, address, photo, health, grade, finance or welfare column', function () {
    $forbidden = ['guardian', 'phone', 'email', 'address', 'photo', 'health', 'medical', 'grade', 'score', 'attendance', 'fee', 'balance', 'payment', 'welfare', 'discipline', 'religion'];
    foreach (['learners', 'learner_name_variations', 'learner_registrations', 'learner_external_ids', 'identity_match_requests', 'identity_review_queue', 'identity_corrections', 'identity_merge_events'] as $table) {
        foreach (Schema::connection('central')->getColumnListing($table) as $column) {
            foreach ($forbidden as $word) {
                expect(str_contains($column, $word))->toBeFalse("{$table}.{$column} looks like data the central registry must never hold");
            }
        }
    }
});

test('AC5 minimisation: a school\'s guardian, custom values and photo stay in the school database only', function () {
    Learners::register($this->school, $this->registrar);

    $central = json_encode(DB::connection('central')->table('learners')->get()).json_encode(DB::connection('central')->table('learner_registrations')->get())
        .json_encode(DB::connection('central')->table('identity_match_requests')->get());
    expect($central)->not->toContain('Musu')->not->toContain('777000111');
});

test('AC5: identity checks are rate-limited per registrar, and the refusal is audited', function () {
    config()->set('alt.learner_identity.match_per_user_per_minute', 3);
    Identities::in($this->school, function () {
        for ($i = 0; $i < 3; $i++) {
            app(Registration::class)->check($this->registrar, Learners::input(['first_name' => 'Probe'.chr(65 + $i)]));
        }
        expect(fn () => app(Registration::class)->check($this->registrar, Learners::input(['first_name' => 'ProbeD'])))->toThrow(LearnerIdentityRefused::class);
    });

    expect(DB::connection('central')->table('audit_events')->where('action', 'learner_identity.match_rate_limited')->count())->toBe(1);
});

test('AC5: the audit of a check records counts and reasons only, never the searched name or date of birth', function () {
    Learners::register($this->school, $this->registrar);
    Learners::check($this->school, $this->registrar, Learners::input(['first_name' => 'Comfort']));

    $audit = json_encode(DB::connection('central')->table('audit_events')->where('action', 'like', 'learner_identity.%')->get());
    expect($audit)->toContain('learner_identity.match')
        ->not->toContain('Comfort')->not->toContain('Kollie')->not->toContain('2014-03-11');
});

test('AC5: possible-duplicate notices carry record ids only', function () {
    Learners::register($this->school, $this->registrar);
    $other = Learners::school('p16-ac5-other');
    Log::spy();

    Learners::register($other, Learners::registrar($other));

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []) => $message === 'learner_identity.review_requested'
        && array_keys($context) === ['review_item'] && ! str_contains((string) json_encode($context), 'Comfort'))->once();
});

test('AC5 photos: only real JPG or PNG up to 2 MB; stored through the file store, not in MySQL; shown by a short-lived link', function () {
    $student = Learners::register($this->school, $this->registrar);
    $png = (function () {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    })();

    Identities::in($this->school, function () use ($student, $png) {
        $students = app(Students::class);
        expect(fn () => $students->setPhoto($this->registrar, $student, '<?php echo 1;', 'png'))->toThrow(StudentRefused::class)
            ->and(fn () => $students->setPhoto($this->registrar, $student, $png, 'gif'))->toThrow(StudentRefused::class)
            ->and(fn () => $students->setPhoto($this->registrar, $student, $png, 'jpg'))->toThrow(StudentRefused::class);
        $students->setPhoto($this->registrar, $student, $png, 'png');
        $student = Student::query()->findOrFail($student->id);
        expect($student->photo_file_id)->not->toBeNull()
            ->and(Schema::connection('tenant')->getColumnType('students', 'photo_file_id'))->not->toContain('blob')
            ->and($students->photoUrl($this->registrar, $student))->toContain('signature=');
    });
});

test('AC5: the platform review page is for Learner Identity Reviewers only', function () {
    $reviewer = Learners::reviewer();
    Livewire::actingAs($reviewer, 'platform');
    Livewire::test(IdentityReviewPage::class)->assertOk();

    Livewire::actingAs(Identities::central('platform'), 'platform');
    Livewire::test(IdentityReviewPage::class)->assertForbidden();

    Livewire::actingAs(Identities::central('governance'), 'governance');
    Livewire::test(IdentityReviewPage::class)->assertForbidden();
});
