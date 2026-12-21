<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use InvalidArgumentException;

/**
 * RFC 6238 time-based one-time passwords (HMAC-SHA1/256/512) with RFC 4648 base32 helpers.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Generates a random base32 secret (default 20 bytes = 160 bits). */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /** Encodes binary data as unpadded base32. */
    public static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }
        $bits = '';
        foreach (str_split($data) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    /** Decodes base32 (case-insensitive, padding and spaces ignored). */
    public static function base32Decode(string $text): string
    {
        $text = strtoupper(rtrim(str_replace(' ', '', $text), '='));
        if ($text === '') {
            return '';
        }
        $bits = '';
        foreach (str_split($text) as $ch) {
            $pos = strpos(self::ALPHABET, $ch);
            if ($pos === false) {
                throw new InvalidArgumentException('Invalid base32 character');
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    /**
     * Computes the code for a time (defaults to now).
     * @param string $algo One of sha1, sha256, sha512.
     */
    public static function code(string $secret, ?int $time = null, int $step = 30, int $digits = 6, string $algo = 'sha1'): string
    {
        $counter = intdiv($time ?? time(), $step);
        $packed = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
        $hash = hash_hmac($algo, $packed, self::base32Decode($secret), true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $bin = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);
        return str_pad((string) ($bin % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** Verifies a code allowing +/- `$window` steps of clock drift, using constant-time comparison. */
    public static function verify(string $secret, string $code, int $window = 1, ?int $time = null, int $step = 30, int $digits = 6, string $algo = 'sha1'): bool
    {
        $now = $time ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::code($secret, $now + $i * $step, $step, $digits, $algo), $code)) {
                return true;
            }
        }
        return false;
    }

    /** Builds an `otpauth://` provisioning URI for authenticator apps. */
    public static function uri(string $secret, string $account, string $issuer = 'DjongPHP'): string
    {
        return 'otpauth://totp/' . rawurlencode("{$issuer}:{$account}")
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }
}
