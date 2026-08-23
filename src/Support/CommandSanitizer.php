<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Support;

final class CommandSanitizer
{
    private const SENSITIVE = ['password', 'passwd', 'pwd', 'secret', 'token', 'authorization', 'credential'];

    /**
     * @param array<mixed> $payload
     * @return array<mixed>
     */
    public static function sanitize(array $payload): array
    {
        foreach ($payload as $key => $value) {
            $normalized = strtolower((string)$key);
            if (in_array($normalized, self::SENSITIVE, true)) {
                $payload[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $payload[$key] = self::sanitize($value);
            }
        }

        return $payload;
    }
}
