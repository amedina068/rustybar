<?php

namespace App\Actions\Instance;

use App\Actions\Projects\CreateProject;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Organization;
use App\Models\User;
use App\Support\InstanceSetup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the owner of a self-hosted instance, the first organization and the
 * first project.
 *
 * The `rustybar:install` command and the web setup page both use this action.
 * The owner gets a verified email and the owner role in the organization.
 */
class CreateInstanceOwner
{
    use PasswordValidationRules, ProfileValidationRules;

    public const DEFAULT_ORGANIZATION = 'My organization';

    public const DEFAULT_PROJECT = 'My first project';

    public function __construct(private CreateProject $createProject) {}

    /**
     * @param  array{name: string, email: string, password: string, password_confirmation?: string, organization?: string|null, project?: string|null}  $input
     */
    public function create(array $input): User
    {
        return DB::transaction(fn (): User => $this->createOwner($input));
    }

    /**
     * Create the owner only when the instance has no user yet. Two requests
     * can pass the first check at the same time. The lock and the second check
     * inside the transaction make sure that only one owner gets created.
     * Returns null when a user already exists.
     *
     * @param  array{name: string, email: string, password: string, password_confirmation?: string, organization?: string|null, project?: string|null}  $input
     */
    public function createFirstOwner(array $input): ?User
    {
        return Cache::lock('rustybar:instance-setup', 30)->block(10, function () use ($input): ?User {
            return DB::transaction(function () use ($input): ?User {
                if (! InstanceSetup::isNeeded()) {
                    return null;
                }

                return $this->createOwner($input);
            });
        });
    }

    /**
     * @param  array{name: string, email: string, password: string, password_confirmation?: string, organization?: string|null, project?: string|null}  $input
     */
    private function createOwner(array $input): User
    {
        $input['organization'] = trim((string) ($input['organization'] ?? '')) ?: self::DEFAULT_ORGANIZATION;
        $input['project'] = trim((string) ($input['project'] ?? '')) ?: self::DEFAULT_PROJECT;
        $input['password_confirmation'] ??= $input['password'];

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'organization' => ['required', 'string', 'max:255'],
            'project' => ['required', 'string', 'max:255'],
        ])->validate();

        $user = User::query()->create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        $user->forceFill(['is_owner' => true, 'email_verified_at' => now()])->save();

        $organization = Organization::query()->create([
            'name' => $input['organization'],
            'slug' => Organization::uniqueSlug($input['organization']),
        ]);
        $organization->users()->attach($user->id, ['role' => Organization::ROLE_OWNER]);

        $this->createProject->handle($organization, $input['project']);

        return $user;
    }
}
