<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (RFC 6238, 30-second steps, 6 digits, SHA-1 for authenticator-app compatibility) through pragmarx/google2fa.
 * The QR code is an inline SVG built on the server: the secret never leaves for a third-party QR service.
 */
final class Totp
{
    private readonly Google2FA $engine;

    public function __construct()
    {
        $this->engine = new Google2FA;
    }

    /** A new 160-bit secret, Base32. */
    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    public function provisioningUri(string $account, string $secret): string
    {
        return $this->engine->getQRCodeUrl((string) config('alt.auth.mfa.issuer'), $account, $secret);
    }

    public function qrSvg(string $account, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($this->provisioningUri($account, $secret));
    }

    /**
     * The time step the code belongs to when it is valid and newer than $lastUsedStep (replay protection), or null.
     */
    public function verify(string $secret, string $code, ?int $lastUsedStep): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        // google2fa returns the matched step only when a previous step is given (0 = none used yet).
        $step = $this->engine->verifyKeyNewer($secret, $code, $lastUsedStep ?? 0, (int) config('alt.auth.mfa.totp_window'), self::step());

        return is_int($step) ? $step : null;
    }

    /** The code of the current time step (for tests and the E2E fixture only). */
    public function currentCode(string $secret): string
    {
        return $this->engine->oathTotp($secret, self::step());
    }

    /** The current RFC 6238 time step, from the application clock (so tests can travel in time). */
    public static function step(): int
    {
        return intdiv(CarbonImmutable::now()->getTimestamp(), 30);
    }
}
