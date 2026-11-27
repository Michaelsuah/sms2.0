<?php

declare(strict_types=1);

// AC6: the security review of Prompt 05 passed with no blocking findings (security-engineer, mandatory review).

test('AC6: the Prompt 05 security review is recorded with no open blocking findings', function () {
    $file = dirname(__DIR__, 3).'/docs/reviews/prompt-05-security-review.md';

    expect(file_exists($file))->toBeTrue();

    $review = (string) file_get_contents($file);

    expect($review)->toContain('Reviewer: security-engineer')
        ->and($review)->toMatch('/^Verdict: (Pass|Pass with non-blocking findings)$/m')
        ->and($review)->toMatch('/^Open blocking findings: 0$/m');
});
