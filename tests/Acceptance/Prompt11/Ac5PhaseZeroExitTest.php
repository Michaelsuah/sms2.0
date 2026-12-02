<?php

declare(strict_types=1);

// Prompt 11 AC5 (OPS-06, §27 Phase 0 exit): "The Phase 0 exit gate is documented and signed off." The exit document
// must name each §27 Phase 0 exit condition and the Prompt 11 task 9 items, point to evidence files that exist, and
// carry the chief-architect sign-off and a verdict.

test('the Phase 0 exit document covers every gate with evidence that exists, and is signed off', function () {
    $root = dirname(__DIR__, 3);
    $doc = is_file($root.'/docs/evidence/PHASE_0_EXIT.md') ? (string) file_get_contents($root.'/docs/evidence/PHASE_0_EXIT.md') : '';

    expect($doc)->not->toBe('');
    foreach (['test school can be provisioned', 'cross-tenant access tests fail as expected', 'restore test passes', 'MFA enforcement', 'feature-state'] as $gate) {
        expect(mb_strtolower($doc))->toContain(mb_strtolower($gate));
    }

    preg_match_all('#`(docs/evidence/[^`*]+)`#', $doc, $m);
    expect($m[1])->not->toBe([]);
    foreach ($m[1] as $path) {
        expect(file_exists($root.'/'.rtrim($path, '/')))->toBeTrue("missing evidence: {$path}");
    }

    // Only an actual approval counts: a pending or conditional line does not satisfy the gate.
    expect($doc)->toMatch('/^Sign-off: chief-architect — APPROVED \(\d{4}-\d{2}-\d{2}\)/m')
        ->and($doc)->toMatch('/Verdict: (PASS|PASS WITH RECORDED DEFERRALS)/');
});
