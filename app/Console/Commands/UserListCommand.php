<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists the users of the instance, to find the email for
 * `rustybar:user:password` and `rustybar:token:create --user`.
 */
class UserListCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:user:list
        {--search= : Show only the users whose name or email contains this text}
        {--json : Write one JSON object to stdout}';

    protected $description = 'List the users of this instance';

    public function handle(): int
    {
        $users = self::search(trim((string) $this->option('search')));

        if ($this->wantsJson()) {
            return $this->respond(self::EXIT_OK, [
                'users' => $users->map(fn (User $user): array => self::describe($user))->values()->all(),
            ]);
        }

        if ($users->isEmpty()) {
            $this->components->info('No user matches.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Email', 'Owner', 'Organizations', 'Created'],
            $users->map(fn (User $user): array => [
                $user->id,
                $user->name,
                $user->email,
                $user->is_owner ? 'yes' : 'no',
                $user->organizations->map(fn (Organization $organization): string => "{$organization->name} (".data_get($organization, 'pivot.role').')')->implode(', '),
                $user->created_at?->toDateString(),
            ]),
        );

        return self::SUCCESS;
    }

    /**
     * The users whose name or email contains the text, oldest first.
     *
     * @return Collection<int, User>
     */
    public static function search(string $search, ?int $limit = null): Collection
    {
        return User::query()
            ->with('organizations:id,name,slug')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';

                $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->orderBy('id')
            ->when($limit !== null, fn (Builder $query) => $query->limit($limit))
            ->get();
    }

    /**
     * The user fields that the CLI and the instance-admin MCP server show.
     *
     * @return array<string, mixed>
     */
    public static function describe(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_owner' => $user->is_owner,
            'email_verified' => $user->email_verified_at !== null,
            'two_factor' => $user->two_factor_confirmed_at !== null,
            'organizations' => $user->organizations->map(fn (Organization $organization): array => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'role' => data_get($organization, 'pivot.role'),
            ])->values()->all(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
