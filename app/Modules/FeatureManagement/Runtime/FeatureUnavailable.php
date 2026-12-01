<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A request refused by feature state (§8.7.3, §8.7.4). Inactive or not entitled/released: 404 with a friendly "not
 * active" page (the module does not exist for this school; nothing about its records is disclosed). Read-only and the
 * request would create or change something: 403 with a "read-only" page. JSON callers get problem+json.
 */
final class FeatureUnavailable extends HttpException
{
    private function __construct(int $status, private readonly bool $readOnly)
    {
        parent::__construct($status, $readOnly
            ? 'This part of the system is read-only for your school. You can view, print and export, but not make changes.'
            : 'This part of the system is not active for your school.');
    }

    public static function notActive(): self
    {
        return new self(404, false);
    }

    public static function readOnly(): self
    {
        return new self(403, true);
    }

    public static function for(FeatureState $state): self
    {
        return $state->effective() === FeatureState::ReadOnly ? self::readOnly() : self::notActive();
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    public function render(Request $request): Response|JsonResponse
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'type' => 'about:blank',
                'title' => $this->readOnly ? 'Read-only' : 'Not active',
                'status' => $this->getStatusCode(),
                'detail' => $this->getMessage(),
            ], $this->getStatusCode(), ['Content-Type' => 'application/problem+json']);
        }

        return new Response(view('features::unavailable', ['readOnly' => $this->readOnly])->render(), $this->getStatusCode());
    }
}
