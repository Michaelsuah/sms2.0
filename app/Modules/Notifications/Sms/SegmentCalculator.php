<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Sms;

/**
 * Counts SMS segments (§12.5 "message segments (160 GSM-7 or 70 Unicode characters per segment)"; D18-3, Q-061).
 *
 * - A message written only with the GSM 03.38 alphabet is GSM-7. Characters of the extension table (^ { } \ [ ~ ] | €
 *   and form feed) take two septets, as on the network.
 * - Any other character makes the whole message Unicode (UCS-2), counted in UTF-16 code units (an emoji takes two).
 * - One segment holds 160 GSM-7 / 70 Unicode units; a longer message is split into parts of 153 / 67 (D18-3), which is
 *   how carriers bill long messages, so credits are never under-reserved. A two-septet extension character or a
 *   surrogate pair is never split between parts. The sizes are configuration (EV-10).
 * - An empty message has no segments (and is refused by the senders).
 */
final class SegmentCalculator
{
    public const GSM7 = 'gsm7';

    public const UCS2 = 'ucs2';

    /** GSM 03.38 basic character set (one septet each), including LF and CR. */
    private const BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** GSM 03.38 extension table (escape + character: two septets each). */
    private const EXTENDED = "^{}\\[~]|€\f";

    public function count(string $text): SegmentCount
    {
        $gsm = [];
        foreach (mb_str_split($text) as $char) {
            if (mb_strpos(self::BASIC, $char) !== false) {
                $gsm[] = 1;
            } elseif (mb_strpos(self::EXTENDED, $char) !== false) {
                $gsm[] = 2;
            } else {
                $gsm = null;
                break;
            }
        }

        if ($gsm !== null) {
            return $this->segments(self::GSM7, $gsm, (int) config('alt.sms.segment_size_gsm7'), (int) config('alt.sms.multipart_size_gsm7'));
        }

        // UTF-16 code units per character: 2 for characters outside the Basic Multilingual Plane (emoji).
        $units = array_map(fn (string $c) => mb_ord($c) > 0xFFFF ? 2 : 1, mb_str_split($text));

        return $this->segments(self::UCS2, $units, (int) config('alt.sms.segment_size_unicode'), (int) config('alt.sms.multipart_size_unicode'));
    }

    /**
     * @param  list<int>  $sizes  units per character; a character (escape pair, surrogate pair) is never split across parts
     */
    private function segments(string $encoding, array $sizes, int $single, int $multi): SegmentCount
    {
        $units = array_sum($sizes);
        if ($units === 0) {
            return new SegmentCount($encoding, 0, 0, $single, $single);
        }
        if ($units <= $single) {
            return new SegmentCount($encoding, $units, 1, $single, $single - $units);
        }
        $segments = 1;
        $used = 0;
        foreach ($sizes as $size) {
            if ($used + $size > $multi) {
                $segments++;
                $used = 0;
            }
            $used += $size;
        }

        return new SegmentCount($encoding, $units, $segments, $multi, $multi - $used);
    }
}
