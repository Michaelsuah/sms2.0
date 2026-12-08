<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

/**
 * Removes the metadata of a correction photo before it is stored (security review L4, data minimisation §18): EXIF and
 * XMP can carry the device, its owner and the GPS position of where the photo was taken. JPEG and PNG are decoded and
 * re-encoded with GD, which writes pixels only. WebP (no GD WebP support in the image) keeps its pixels unchanged and
 * loses its EXIF and XMP chunks. Anything that does not decode is refused.
 */
final class PhotoSanitizer
{
    public function clean(string $contents, string $extension): string
    {
        return match ($extension) {
            'jpg', 'jpeg' => $this->reencode($contents, fn (\GdImage $image) => imagejpeg($image, null, 88)),
            'png' => $this->reencode($contents, function (\GdImage $image) {
                imagesavealpha($image, true);

                return imagepng($image, null, 6);
            }),
            'webp' => $this->webpWithoutMetadata($contents),
            default => throw $this->refused(),
        };
    }

    /** @param  \Closure(\GdImage): bool  $write */
    private function reencode(string $contents, \Closure $write): string
    {
        $image = @imagecreatefromstring($contents);
        if (! $image instanceof \GdImage) {
            throw $this->refused();
        }
        ob_start();
        $ok = $write($image);
        $out = (string) ob_get_clean();
        imagedestroy($image);
        if (! $ok || $out === '') {
            throw $this->refused();
        }

        return $out;
    }

    /** RIFF container: drop the EXIF and "XMP " chunks and clear their flags in VP8X. */
    private function webpWithoutMetadata(string $contents): string
    {
        if (strlen($contents) < 20 || substr($contents, 0, 4) !== 'RIFF' || substr($contents, 8, 4) !== 'WEBP') {
            throw $this->refused();
        }
        $chunks = '';
        $offset = 12;
        $length = strlen($contents);
        while ($offset + 8 <= $length) {
            $id = substr($contents, $offset, 4);
            $size = unpack('V', substr($contents, $offset + 4, 4))[1];
            $padded = $size + ($size % 2);
            if ($offset + 8 + $size > $length) {
                throw $this->refused();
            }
            $chunk = substr($contents, $offset, 8 + $padded);
            if ($id === 'VP8X' && $size >= 1) {
                // Flags byte: bit 3 = EXIF, bit 2 = XMP.
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
            }
            if ($id !== 'EXIF' && $id !== 'XMP ') {
                $chunks .= $chunk;
            }
            $offset += 8 + $padded;
        }
        if ($chunks === '') {
            throw $this->refused();
        }

        return 'RIFF'.pack('V', 4 + strlen($chunks)).'WEBP'.$chunks;
    }

    private function refused(): LocationRefused
    {
        return new LocationRefused('This photo could not be read. Choose a JPG, PNG or WebP photo of at most 2 MB.', ['photo' => 'This photo could not be read.']);
    }
}
