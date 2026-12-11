<?php

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites a person by email to an organization.
 *
 * The members page and the `invite-user` tool of the instance-admin MCP
 * server use this action. A new invitation replaces the pending invitation
 * of the same email. The table keeps only the SHA-256 of the token, so the
 * caller gets the link one time. The caller checks who can invite.
 */
class InviteMember
{
    /**
     * @return array{invitation: OrganizationInvitation, url: string, status: 'created'|'renewed'}
     *
     * @throws ValidationException when the person is already a member
     */
    public function handle(Organization $organization, string $email, string $role, ?User $inviter): array
    {
        $email = Str::lower(trim($email));

        if ($organization->users()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already a member.']);
        }

        $token = OrganizationInvitation::newToken();

        [$invitation, $renewed] = DB::transaction(function () use ($organization, $email, $role, $token, $inviter): array {
            $renewed = OrganizationInvitation::query()
                ->where('organization_id', $organization->id)
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->delete() > 0;

            $invitation = OrganizationInvitation::query()->create([
                'organization_id' => $organization->id,
                'email' => $email,
                'role' => $role,
                'token_hash' => OrganizationInvitation::hashToken($token),
                'invited_by_user_id' => $inviter?->id,
                'expires_at' => now()->addDays(OrganizationInvitation::LIFETIME_DAYS),
            ]);

            return [$invitation, $renewed];
        });

        return [
            'invitation' => $invitation,
            'url' => route('invitations.show', ['token' => $token]),
            'status' => $renewed ? 'renewed' : 'created',
        ];
    }
}
