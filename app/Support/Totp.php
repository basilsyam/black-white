<?php

namespace App\Support;

/**
 * Minimal zero-dependency RFC 6238 TOTP & single-use recovery codes helper.
 * Compatible with Google Authenticator and Microsoft Authenticator.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $length = 32): string
    {
        $bytes = random_bytes($length);
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::ALPHABET[ord($bytes[$i]) & 31];
        }

        return $secret;
    }

    public static function codeFor(string $secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $key = self::base32Decode($secret);
        $counter = intdiv($timestamp ?? time(), $period);
        $binaryCounter = pack('N*', 0).pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function verify(string $secret, string $code, int $window = 1, int $period = 30): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/\A\d{6}\z/', $normalized)) {
            return false;
        }

        $now = time();
        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = self::codeFor($secret, $now + ($offset * $period), $period);
            if (hash_equals($expected, $normalized)) {
                return true;
            }
        }

        return false;
    }

    public static function otpauthUri(string $issuer, string $accountLabel, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$accountLabel);

        return "otpauth://totp/{$label}?secret={$secret}&issuer=".rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    /**
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            $formatted = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
            $plain[] = $formatted;
            $hashed[] = hash('sha256', self::normalizeRecoveryCode($formatted));
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    public static function normalizeRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    /**
     * @param  list<string>  $hashedCodes
     * @return array{matched: bool, remaining: list<string>}
     */
    public static function consumeRecoveryCode(array $hashedCodes, string $input): array
    {
        $needle = hash('sha256', self::normalizeRecoveryCode($input));
        $matched = false;
        $remaining = [];

        foreach ($hashedCodes as $storedHash) {
            if (! $matched && is_string($storedHash) && hash_equals($storedHash, $needle)) {
                $matched = true;

                continue;
            }
            $remaining[] = $storedHash;
        }

        return ['matched' => $matched, 'remaining' => $remaining];
    }

    private static function base32Decode(string $secret): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $val = strpos(self::ALPHABET, $clean[$i]);
            if ($val === false) {
                continue;
            }
            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;
            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
