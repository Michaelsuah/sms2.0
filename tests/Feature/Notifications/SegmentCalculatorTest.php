<?php

declare(strict_types=1);

use App\Modules\Notifications\Sms\SegmentCalculator;

// Feature-level because the part sizes come from config/alt.php (D18-3).
// §12.5 "segments × recipients" and Prompt 18 task 6 (D18-3, Q-061): GSM-7 160 single / 153 per part; UCS-2 70 single /
// 67 per part; extension characters count twice; a part never splits an extension pair or a surrogate pair.

function smsSegments(string $text): array
{
    $c = (new SegmentCalculator)->count($text);

    return [$c->encoding, $c->units, $c->segments];
}

test('GSM-7: 160 characters are one part, 161 are two parts of 153', function () {
    expect(smsSegments(str_repeat('a', 160)))->toBe(['gsm7', 160, 1])
        ->and(smsSegments(str_repeat('a', 161)))->toBe(['gsm7', 161, 2])
        ->and(smsSegments(str_repeat('a', 306)))->toBe(['gsm7', 306, 2])
        ->and(smsSegments(str_repeat('a', 307)))->toBe(['gsm7', 307, 3])
        ->and(smsSegments(''))->toBe(['gsm7', 0, 0]); // an empty message is refused before costing
});

test('GSM-7 extension characters (€ [ ] { } ~ ^ | \\) count as two and are never split across parts', function () {
    expect(smsSegments(str_repeat('€', 80)))->toBe(['gsm7', 160, 1])
        ->and(smsSegments(str_repeat('€', 81)))->toBe(['gsm7', 162, 2])
        // 152 plain characters then one "€": the pair does not fit in the first part's last unit, so it moves on.
        ->and((new SegmentCalculator)->count(str_repeat('a', 152).'€'.str_repeat('a', 152))->segments)->toBe(3)
        ->and(smsSegments('Fees: L$500 [term 1] {paid} ~ ^ | \\'))->toBe(['gsm7', 43, 1]);
});

test('Liberian names, accented GSM letters and line breaks stay GSM-7; anything else switches the whole message to UCS-2', function () {
    expect(smsSegments("Dear Mrs. Kollie,\nKpoto's report is ready. Ébène à l'école."))->toBe(['gsm7', 59, 1])
        ->and(smsSegments('Curly quote ’ makes it Unicode')[0])->toBe('ucs2')
        ->and(smsSegments(str_repeat('ê', 70)))->toBe(['ucs2', 70, 1])
        ->and(smsSegments(str_repeat('ê', 71)))->toBe(['ucs2', 71, 2])
        ->and(smsSegments(str_repeat('ê', 134)))->toBe(['ucs2', 134, 2])
        ->and(smsSegments(str_repeat('ê', 135)))->toBe(['ucs2', 135, 3]);
});

test('UCS-2: an emoji is a surrogate pair (two units) and is never split across parts', function () {
    expect(smsSegments('😀'))->toBe(['ucs2', 2, 1])
        ->and(smsSegments(str_repeat('😀', 35)))->toBe(['ucs2', 70, 1])
        ->and(smsSegments(str_repeat('😀', 36)))->toBe(['ucs2', 72, 2])
        // 66 units then an emoji: 68 > 67, so the pair starts the second part.
        ->and((new SegmentCalculator)->count(str_repeat('ê', 66).'😀'.str_repeat('ê', 66))->segments)->toBe(3);
});

test('the preview tells the sender how much room is left in the current part', function () {
    $c = (new SegmentCalculator)->count(str_repeat('a', 150));
    expect($c->perSegment)->toBe(160)->and($c->remainingInSegment)->toBe(10);
    $c = (new SegmentCalculator)->count(str_repeat('a', 200));
    expect($c->perSegment)->toBe(153)->and($c->remainingInSegment)->toBe(106);
});
