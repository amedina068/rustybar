<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Models\Organization;
use App\Models\User;
use App\Support\Instance\Projects;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
#[Description('Adds a person by email to an organization as a member or an admin. The default organization is the organization of the first owner. A new person gets an account and a one-time link that sets the password (set_password_url). The tool also sends the link through the app mailer when send_email is true (the default). A person who already has an account gets the membership only. The owner role stays on the command line.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(true)]
class InviteUserTool extends AdminTool
{
    public const ROLES = [Organization::ROLE_MEMBER, Organization::ROLE_ADMIN];

    public function handle(Request $request): Response
    {
        return $this->audited($request, function () use ($request): Response {
            $input = $request->validate([
                'email' => ['required', 'email', 'max:255'],
                'name' => ['nullable', 'string', 'max:255'],
                'organization' => ['nullable', 'string', 'max:255'],
                'role' => ['nullable', 'string', Rule::in(self::ROLES)],
                'send_email' => ['nullable', 'boolean'],
            ]);

            $organization = Projects::organization($input['organization'] ?? null);

            if (! $organization) {
                return self::error('organization_not_found', 'The organization does not exist.', 'Call `list-projects` to read the organization slugs.');
            }

            $email = Str::lower(trim($input['email']));
            $role = $input['role'] ?? Organization::ROLE_MEMBER;
            $user = User::query()->where('email', $email)->first();

            if ($user && $user->organizations()->whereKey($organization->id)->exists()) {
                return self::error('already_member', "{$email} is already a member of {$organization->name}.", 'Call `list-users` to read the members. A role change stays in the dashboard.');
            }

            $created = ! $user;

            $user = DB::transaction(function () use ($user, $email, $input, $organization, $role): User {
                $user ??= tap(User::query()->create([
                    'name' => $input['name'] ?? Str::of($email)->before('@')->headline()->toString(),
                    'email' => $email,
                    // Nobody knows this password. The person sets one with the link.
                    'password' => Str::password(40),
                ]), fn (User $user) => $user->forceFill(['email_verified_at' => now()])->save());

                $organization->users()->attach($user->id, ['role' => $role]);

                return $user;
            });

            $link = $created ? $this->setPasswordUrl($user) : null;

            return self::ok([
                'status' => $created ? 'created' : 'added',
                'email' => $user->email,
                'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
                'role' => $role,
                'set_password_url' => $link,
                'set_password_url_expires_in_minutes' => $link ? (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60) : null,
                ...$this->sendEmail(($input['send_email'] ?? true) && $link !== null, $user, $organization, (string) $link),
            ]);
        });
    }

    private function setPasswordUrl(User $user): string
    {
        $token = Password::broker()->createToken($user);

        return rtrim((string) config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $user->email], absolute: false);
    }

    /**
     * @return array{email_sent: bool, email_error: string|null}
     */
    private function sendEmail(bool $send, User $user, Organization $organization, string $link): array
    {
        if (! $send) {
            return ['email_sent' => false, 'email_error' => null];
        }

        try {
            Mail::raw(
                "You have an account on rustybar, in the organization {$organization->name}.\n\nSet your password with this link. It works one time:\n{$link}\n",
                fn (Message $message) => $message->to($user->email)->subject("Your rustybar account for {$organization->name}"),
            );
        } catch (Throwable $exception) {
            report($exception);

            return ['email_sent' => false, 'email_error' => 'The email was not sent ('.class_basename($exception).'). Give set_password_url to the person.'];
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
            'name' => $schema->string()->description('The name of the person. The default comes from the email.'),
            'organization' => $schema->string()->description('The id or slug of the organization. The default is the organization of the first owner.'),
            'role' => $schema->string()->enum(self::ROLES)->description('The role in the organization. The default is member.'),
            'send_email' => $schema->boolean()->description('Send the link by email. The default is true.'),
        ];
    }
}
