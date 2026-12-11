<?php

namespace App\Mcp\Admin\Tools;

use App\Actions\Organizations\InviteMember;
use App\Mcp\Admin\AdminTool;
use App\Models\Organization;
use App\Models\User;
use App\Support\Instance\Projects;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Name('invite-user')]
#[Title('Invite a user')]
#[Description('Invites a person by email to an organization as a member or an admin, the same invitation as the members page. The default organization is the organization of the first owner. It returns the invitation link (invite_url), which works for 7 days. The person opens it, makes an account or logs in, and joins. The tool also sends the link through the app mailer when send_email is true (the default). A second call for a pending invitation renews it. The owner role stays on the dashboard and the command line. Without confirm: true, the tool returns a preview and invites nobody.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(true)]
class InviteUserTool extends AdminTool
{
    public const ROLES = [Organization::ROLE_MEMBER, Organization::ROLE_ADMIN];

    public function handle(Request $request, InviteMember $invite): Response
    {
        return $this->audited($request, function () use ($request, $invite): Response {
            $input = $request->validate([
                'email' => ['required', 'email', 'max:255'],
                'organization' => ['nullable', 'string', 'max:255'],
                'role' => ['nullable', 'string', Rule::in(self::ROLES)],
                'send_email' => ['nullable', 'boolean'],
                'confirm' => ['nullable', 'boolean'],
            ]);

            $organization = Projects::organization($input['organization'] ?? null);

            if (! $organization) {
                return self::error('organization_not_found', 'The organization does not exist.', 'Call `list-projects` to read the organization slugs.');
            }

            $role = $input['role'] ?? Organization::ROLE_MEMBER;
            $email = Str::lower(trim($input['email']));
            $sendEmail = $input['send_email'] ?? true;

            if ($organization->users()->where('email', $email)->exists()) {
                return self::alreadyMember($email, $organization);
            }

            if ($preview = $this->preview($request, [
                'action' => 'invite',
                'email' => $email,
                'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
                'role' => $role,
                'send_email' => $sendEmail,
            ])) {
                return $preview;
            }
            // Over HTTP the caller is an owner. Over stdio the first owner invites.
            $inviter = $request->user() instanceof User ? $request->user() : self::userOrOwner(null);

            try {
                $result = $invite->handle($organization, $email, $role, $inviter);
            } catch (ValidationException) {
                return self::alreadyMember($email, $organization);
            }

            $invitation = $result['invitation'];

            return self::ok([
                'status' => $result['status'],
                'email' => $invitation->email,
                'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
                'role' => $role,
                'invite_url' => $result['url'],
                'expires_at' => $invitation->expires_at->toIso8601String(),
                ...$this->sendEmail($sendEmail, $invitation->email, $organization, $result['url']),
            ]);
        });
    }

    private static function alreadyMember(string $email, Organization $organization): Response
    {
        return self::error('already_member', "{$email} is already a member of {$organization->name}.", 'Call `list-users` to read the members. A role change stays in the dashboard.');
    }

    /**
     * @return array{email_sent: bool, email_error: string|null}
     */
    private function sendEmail(bool $send, string $email, Organization $organization, string $url): array
    {
        if (! $send) {
            return ['email_sent' => false, 'email_error' => null];
        }

        try {
            Mail::raw(
                "You are invited to the organization {$organization->name} on rustybar.\n\nOpen this link to join. It works for 7 days:\n{$url}\n",
                fn (Message $message) => $message->to($email)->subject("Join {$organization->name} on rustybar"),
            );
        } catch (Throwable $exception) {
            report($exception);

            return ['email_sent' => false, 'email_error' => 'The email was not sent ('.class_basename($exception).'). Give invite_url to the person.'];
        }

        return ['email_sent' => true, 'email_error' => null];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'email' => $schema->string()->description('The email of the person.')->required(),
            'organization' => $schema->string()->description('The id or slug of the organization. The default is the organization of the first owner.'),
            'role' => $schema->string()->enum(self::ROLES)->description('The role in the organization. The default is member.'),
            'send_email' => $schema->boolean()->description('Send the link by email. The default is true.'),
            'confirm' => $schema->boolean()->description('Set to true after the human approved the preview.'),
        ];
    }
}
