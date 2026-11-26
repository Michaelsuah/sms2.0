<?php

declare(strict_types=1);

// Prompt 03 AC5: branch protection is applied or documented. This test proves the documentation states the
// required checks, the review rule and no force-push to main, and that the checks match the CI jobs.
// Review count: Prompt 03 task 7 asks for one review; AfroLandTech decided on 26 Nov 2026 (Q-095,
// docs/decisions/2026-11-26-prompt-03-decisions.md) to require 0 reviews while there is a single maintainer, with
// the checks binding administrators too. The target of 1 review stays documented for when a second reviewer exists.

test('AC5: branch protection is documented with the Q-095 review rule, required checks and no force-push', function () {
    expect((string) file_get_contents(base_path('docs/engineering/branch-protection.md')))
        ->toContain('| Required approving reviews | **0 for now** (Q-095')
        ->toContain('Target once a second reviewer exists: **1**')
        ->toContain('| Apply to administrators | **Yes**')
        ->toContain('| Allow force pushes | **No** |')
        ->toContain('| Require status checks to pass | Yes')
        ->toContain('<!-- required-checks:start -->');
});

test('AC5: every documented required check is a CI job', function () {
    preg_match('/<!-- required-checks:start -->(.*?)<!-- required-checks:end -->/s', (string) file_get_contents(base_path('docs/engineering/branch-protection.md')), $m);
    preg_match_all('/^\| `([^`]+)` \|/m', $m[1], $checks);
    $workflow = (string) file_get_contents(base_path('.github/workflows/ci.yml'));

    expect($checks[1])->toHaveCount(9)
        ->each(fn ($check) => $check->toBeString()->and($workflow)->toContain("    name: {$check->value}\n"));
});

test('AC5: a script applies the documented protection only after confirmation, binding administrators', function () {
    expect((string) file_get_contents(base_path('scripts/apply-branch-protection.sh')))
        ->toContain('read -r -p')
        ->toContain('enforce_admins: true')
        ->toContain('allow_force_pushes: false')
        ->toContain('allow_deletions: false')
        ->toContain('app_id: 15368')
        ->toContain('required_approving_review_count: 0');
});
