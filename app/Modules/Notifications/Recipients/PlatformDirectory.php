<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Recipients;

use App\Modules\Authorization\Access\PermissionHolders;
use App\Modules\Students\Support\LiberianPhone;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Resolves recipients of platform messages (§12.6): central users (AfroLandTech staff, governance officers), holders of
 * central permissions, and contacts without an account (onboarding applicants, §15.7). Governance users never consume a
 * school's credits: everything sent from the platform store is charged to the AfroLandTech platform account (D18-2).
 */
final class PlatformDirectory
{
    public function __construct(private readonly PermissionHolders $holders) {}

    /**
     * @param  list<RecipientSpec>  $specs
     * @return list<ResolvedRecipient>
     */
    public function resolve(array $specs): array
    {
        $out = [];
        foreach ($specs as $spec) {
            foreach ($this->one($spec) as $recipient) {
                $out[$recipient->kind.':'.($recipient->id ?? $recipient->email ?? $recipient->phone)] = $recipient;
            }
        }

        return array_values($out);
    }

    /** @return list<ResolvedRecipient> */
    private function one(RecipientSpec $spec): array
    {
        return match ($spec->kind) {
            'central_user' => $this->users([(string) $spec->id]),
            'group:holders' => $this->users($this->holders->central((array) ($spec->params['permissions'] ?? []), $spec->params['domain'] ?? null)),
            'contact' => [new ResolvedRecipient('contact', null, (string) ($spec->params['name'] ?? ''),
                LiberianPhone::normalize(is_string($spec->params['phone'] ?? null) ? $spec->params['phone'] : null),
                is_string($spec->params['email'] ?? null) && $spec->params['email'] !== '' ? $spec->params['email'] : null)],
            default => throw new InvalidArgumentException('This recipient cannot be resolved on the platform.'),
        };
    }

    /** @param list<string> $ids @return list<ResolvedRecipient> */
    private function users(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::connection('central')->table('central_users')->whereIn('id', $ids)->where('status', 'active')->orderBy('name')
            ->get(['id', 'name', 'phone', 'email'])
            ->map(fn ($u) => new ResolvedRecipient('central_user', (string) $u->id, (string) $u->name, LiberianPhone::normalize($u->phone), $u->email ?: null, (string) $u->id))
            ->all();
    }
}
