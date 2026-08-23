<?php

declare(strict_types=1);

namespace MongoDB\BSON;

// ext-mongodb 2.x replaced these functions with the Document value object,
// while Hyperf GoTask 3.0 still calls the legacy functions.
if (! function_exists(__NAMESPACE__ . '\\fromPHP')) {
    /** @param array<mixed>|object $value */
    function fromPHP(array|object $value): string
    {
        return (string)Document::fromPHP($value);
    }
}

if (! function_exists(__NAMESPACE__ . '\\toPHP')) {
    /**
     * @param array<mixed>|null $typeMap
     * @return array<mixed>|object
     */
    function toPHP(string $bson, ?array $typeMap = null): array|object
    {
        return Document::fromBSON($bson)->toPHP($typeMap);
    }
}
