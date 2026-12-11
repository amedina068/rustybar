<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/**
 * The first-run state of a self-hosted instance.
 *
 * An instance needs setup while the users table has no rows. The setup token
 * is an HMAC of APP_KEY and a random nonce. The nonce is in a file with mode
 * 600 (config `rustybar.setup.nonce_file`, in /data/.secrets in the image).
 * The boot script of the image runs `rustybar:setup-url --rotate` on each
 * start, so a setup URL from an old log stops working after a restart.
 */
class InstanceSetup
{
    public static function isNeeded(): bool
    {
        return ! User::query()->exists();
    }

    public static function token(): string
    {
        return substr(hash_hmac('sha256', 'rustybar-setup|'.self::nonce(), (string) config('app.key')), 0, 32);
    }

    public static function tokenMatches(?string $token): bool
    {
        return is_string($token) && hash_equals(self::token(), $token);
    }

    public static function url(): string
    {
        return rtrim((string) config('app.url'), '/').'/setup?token='.self::token();
    }

    /**
     * Writes a new nonce. Each old setup URL stops working.
     */
    public static function rotate(): string
    {
        $path = self::nonceFile();
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException("rustybar cannot create the folder {$directory} for the setup token.");
        }

        $nonce = bin2hex(random_bytes(16));
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        $umask = umask(0077);

        try {
            if (@file_put_contents($temporary, $nonce."\n") === false || ! @rename($temporary, $path)) {
                @unlink($temporary);

                throw new RuntimeException("rustybar cannot write the setup token file {$path}.");
            }
        } finally {
            umask($umask);
        }

        @chmod($path, 0600);

        return $nonce;
    }

    /**
     * The current nonce. The first read makes one.
     */
    private static function nonce(): string
    {
        $path = self::nonceFile();
        $nonce = is_file($path) ? trim((string) @file_get_contents($path)) : '';

        return $nonce !== '' ? $nonce : self::rotate();
    }

    private static function nonceFile(): string
    {
        return (string) config('rustybar.setup.nonce_file');
    }
}
