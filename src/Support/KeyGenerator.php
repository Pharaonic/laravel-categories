<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

/**
 * Primary keys for categories with the uuid or ulid key type. Laravel's HasUuids
 * and Str::ulid() start at 9.x, so the package makes its own: a version 7
 * UUID and a ULID, both from the millisecond time and random bits, so keys
 * sort by creation time. Within one process the time never repeats: a key
 * made in the same millisecond as the previous one takes the next millisecond,
 * so keys made one after another always sort in that order.
 *
 * @internal
 */
final class KeyGenerator
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private static int $lastTime = 0;

    /**
     * A version 7 UUID (RFC 9562): 48 bits of Unix time in milliseconds, then
     * random bits. Built here because Str::orderedUuid() needs a big-integer
     * library on the Laravel 6 and 7 lines.
     */
    public static function uuid(): string
    {
        $time = str_pad(dechex(self::time()), 12, '0', STR_PAD_LEFT);
        $random = random_bytes(10);

        $version = 0x7000 | (((ord($random[0]) << 8) | ord($random[1])) & 0x0FFF);
        $variant = 0x8000 | (((ord($random[2]) << 8) | ord($random[3])) & 0x3FFF);

        return sprintf(
            '%s-%s-%04x-%04x-%s',
            substr($time, 0, 8),
            substr($time, 8, 4),
            $version,
            $variant,
            bin2hex(substr($random, 4, 6))
        );
    }

    public static function ulid(): string
    {
        $time = self::time();
        $ulid = '';

        // 48 bits of time: 10 characters of 5 bits, most significant first.
        for ($i = 9; $i >= 0; $i--) {
            $ulid .= self::ALPHABET[($time >> ($i * 5)) & 31];
        }

        // 80 random bits: 16 characters.
        $bytes = random_bytes(10);
        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        foreach (str_split($bits, 5) as $chunk) {
            $ulid .= self::ALPHABET[(int) bindec($chunk)];
        }

        return $ulid;
    }

    /**
     * The Unix time in milliseconds, always above the time of the previous key.
     */
    private static function time(): int
    {
        self::$lastTime = max((int) floor(microtime(true) * 1000), self::$lastTime + 1);

        return self::$lastTime;
    }
}
