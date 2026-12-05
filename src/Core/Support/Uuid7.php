<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Support;

class Uuid7
{
    /**
     * Generate a time-ordered version 7 UUID.
     */
    public static function generate(?int $milliseconds = null): string
    {
        $milliseconds ??= (int) floor(microtime(true) * 1000);

        $bytes = substr(pack('J', $milliseconds << 16), 0, 6).random_bytes(10);

        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
