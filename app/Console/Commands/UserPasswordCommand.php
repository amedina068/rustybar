<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

/**
 * Makes a one-time link that sets a new password, for an instance with no
 * working mail.
 *
 * The command never takes or shows a password, so no password goes into the
 * shell history or an agent log. The link is the same link as the "forgot
 * password" email. It works one time and expires after
 * `auth.passwords.users.expire` minutes.
 */
class UserPasswordCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:user:password
        {email : The email of the user}
        {--reset-two-factor : Turn off two-factor authentication for a user who lost the device}
        {--json : Write one JSON object to stdout}';

    protected $description = 'Make a one-time link that sets a new password for a user, without email';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            return $this->failWith(self::EXIT_BAD_INPUT, 'user_not_found', "No user has the email {$this->argument('email')}.", 'Run php artisan rustybar:user:list to find the email.');
        }

        if ($this->option('reset-two-factor')) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
        }

        $token = Password::broker()->createToken($user);
        $path = route('password.reset', ['token' => $token, 'email' => $user->email], absolute: false);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        $data = [
            'user' => ['id' => $user->id, 'email' => $user->email],
            'reset_url' => rtrim((string) config('app.url'), '/').$path,
            'expires_in_minutes' => $minutes,
            'two_factor_reset' => (bool) $this->option('reset-two-factor'),
        ];

        if (! $this->wantsJson()) {
            $this->components->info("Give this link to {$user->email}. It sets a new password one time and expires in {$minutes} minutes:");
            $this->line("  {$data['reset_url']}");

            if ($data['two_factor_reset']) {
                $this->components->warn('Two-factor authentication is off. The user can turn it on again in the settings.');
            }
        }

        return $this->respond(self::EXIT_OK, $data);
    }
}
