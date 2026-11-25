<?php

// Prompt 00 AC6. The architecture document is authoritative and read-only (governance rule 1).

test('AC6: the architecture document checksum matches the recorded value', function () {
    $document = base_path('docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx');
    $expected = '4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3';

    expect(hash_file('sha256', $document))->toBe($expected)
        ->and(file_get_contents(base_path('planning/architecture-review/SOURCE_DOCUMENT_VERIFICATION.md')))->toContain($expected);
});

test('AC6: the planning, framework and instruction files are present', function (string $path) {
    expect(file_exists(base_path($path)))->toBeTrue();
})->with([
    'CLAUDE.md',
    '.claude/settings.json',
    '.claude/hooks/guard-bash.sh',
    '.claude/hooks/guard-files.sh',
    '.claude/rules/00-governance.md',
    'planning/prompts/_EXECUTION_PROTOCOL.md',
    'planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md',
    'planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md',
]);
