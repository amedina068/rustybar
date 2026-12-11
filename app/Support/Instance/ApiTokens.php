<?php

namespace App\Support\Instance;

use App\Models\User;
use App\Support\TokenAbilities;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Creates, lists and revokes the API tokens from the CLI and the
 * instance-admin MCP server.
 *
 * A product token carries the product abilities of `TokenAbilities`. The
 * default is all of them. An instance-admin token carries only
 * `instance_admin`. Only an owner can hold one, and it expires in 7 days or
 * less. Only the CLI creates it, never an MCP tool.
 */
class ApiTokens
{
    /**
     * @param  list<string>  $abilities
     *
     * @throws InvalidArgumentException when the abilities or the expiry break a rule
     */
    public static function create(User $user, string $name, array $abilities = TokenAbilities::PRODUCT, ?CarbonImmutable $expiresAt = null): NewAccessToken
    {
        $name = trim($name);
        $abilities = array_values(array_unique(array_filter(array_map('trim', $abilities))));

        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('The token name must have 1 to 255 characters.');
        }

        if ($abilities === []) {
            throw new InvalidArgumentException('Give at least one ability.');
        }

        $allowed = [...TokenAbilities::PRODUCT, TokenAbilities::INSTANCE_ADMIN];

        if ($unknown = array_diff($abilities, $allowed)) {
            throw new InvalidArgumentException('Unknown ability: '.implode(', ', $unknown).'. Use one of: '.implode(', ', $allowed).'.');
        }

        if ($expiresAt !== null && $expiresAt->isPast()) {
            throw new InvalidArgumentException('The expiry must be in the future.');
        }

        if (in_array(TokenAbilities::INSTANCE_ADMIN, $abilities, true)) {
            return $user->createToken($name, $abilities, self::checkAdminToken($user, $abilities, $expiresAt));
        }

        return $user->createToken($name, TokenAbilities::normalize($abilities), $expiresAt);
    }

    /**
     * Reads `never`, a duration (`30d`, `12h`, `45m`) or a date.
     *
     * @throws InvalidArgumentException
     */
    public static function parseExpiry(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '' || strtolower($value) === 'never') {
            return null;
        }

        if (preg_match('/^(\d+)\s*([dhm])$/i', $value, $match)) {
            $amount = (int) $match[1];

            return match (strtolower($match[2])) {
                'd' => CarbonImmutable::now()->addDays($amount),
                'h' => CarbonImmutable::now()->addHours($amount),
                default => CarbonImmutable::now()->addMinutes($amount),
            };
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            throw new InvalidArgumentException("The expiry \"{$value}\" is not valid. Use never, a duration like 30d, 12h or 45m, or a date.");
        }
    }

    /**
     * The public fields of a token. Never the hash.
     *
     * @return array{id: int, name: string, user: array{id: int, email: string}|null, abilities: list<string>, last_used_at: string|null, expires_at: string|null, created_at: string|null}
     */
    public static function describe(PersonalAccessToken $token): array
    {
        $owner = $token->tokenable;

        return [
            'id' => $token->id,
            'name' => $token->name,
            'user' => $owner instanceof User ? ['id' => $owner->id, 'email' => $owner->email] : null,
            'abilities' => array_values((array) $token->abilities),
            'last_used_at' => self::date($token->last_used_at),
            'expires_at' => self::date($token->expires_at),
            'created_at' => self::date($token->created_at),
        ];
    }

    /**
     * Returns false when no token has this id.
     */
    public static function revoke(int $id): bool
    {
        $token = PersonalAccessToken::query()->find($id);

        if (! $token) {
            return false;
        }

        $token->delete();

        return true;
    }

    /**
     * @param  list<string>  $abilities
     */
    private static function checkAdminToken(User $user, array $abilities, ?CarbonImmutable $expiresAt): CarbonImmutable
    {
        if (count($abilities) > 1) {
            throw new InvalidArgumentException('An instance_admin token cannot carry other abilities. Create a second token for the product.');
        }

        if (! $user->is_owner) {
            throw new InvalidArgumentException("Only an owner can hold an instance_admin token. {$user->email} is not an owner.");
        }

        $expiresAt ??= CarbonImmutable::now()->addDays(TokenAbilities::ADMIN_DEFAULT_DAYS);

        if ($expiresAt->greaterThan(CarbonImmutable::now()->addDays(TokenAbilities::ADMIN_MAX_DAYS)->addMinute())) {
            throw new InvalidArgumentException('An instance_admin token must expire in '.TokenAbilities::ADMIN_MAX_DAYS.' days or less.');
        }

        return $expiresAt;
    }

    private static function date(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }
}
