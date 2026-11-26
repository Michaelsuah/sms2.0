<?php

// The architecture document is authoritative and read-only (governance rule 1).
// These tests fail when the document, or the checksum recorded for it, changes.

const ARCHITECTURE_DOCUMENT = __DIR__.'/../../../docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx';
const ARCHITECTURE_SHA256 = '4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3';

test('the architecture document is unchanged', function () {
    expect(ARCHITECTURE_DOCUMENT)->toBeFile()
        ->and(hash_file('sha256', ARCHITECTURE_DOCUMENT))->toBe(ARCHITECTURE_SHA256);
});

test('it is the only document in docs/architecture', function () {
    $files = array_values(array_diff(scandir(dirname(ARCHITECTURE_DOCUMENT)), ['.', '..']));

    expect($files)->toBe([basename(ARCHITECTURE_DOCUMENT)]);
});

test('every recorded checksum names this document', function (string $file) {
    expect(file_get_contents(__DIR__.'/../../../'.$file))->toContain(ARCHITECTURE_SHA256);
})->with([
    'CLAUDE.md',
    'planning/architecture-review/SOURCE_DOCUMENT_VERIFICATION.md',
    'planning/verify_programme.py',
]);

test('the text extract of the document is not tracked by git', function () {
    expect(file_get_contents(__DIR__.'/../../../storage/app/private/.gitignore'))->toStartWith('*');
});
