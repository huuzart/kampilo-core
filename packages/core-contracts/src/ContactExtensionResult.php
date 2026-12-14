<?php

namespace Kampilo\Contracts;

use InvalidArgumentException;
use JsonException;

final readonly class ContactExtensionResult
{
    /** @param array<string,mixed> $data */
    public function __construct(public array $data, public ?int $count = null, public ?string $href = null)
    {
        if (($count !== null && $count < 0) || ($data !== [] && array_is_list($data))) {
            throw new InvalidArgumentException('INVALID_CONTACT_EXTENSION_RESULT');
        }
        self::validateValue($data, 0);
        try {
            if (strlen(json_encode($data, JSON_THROW_ON_ERROR, 12)) > 65536) {
                throw new InvalidArgumentException('CONTACT_EXTENSION_RESULT_TOO_LARGE');
            }
        } catch (JsonException) {
            throw new InvalidArgumentException('INVALID_CONTACT_EXTENSION_RESULT');
        }
        if ($href !== null && (strlen($href) > 2048 || ! str_starts_with($href, '/organisations/') || preg_match('/[\\\\\x00-\x20\x7f]/', $href))) {
            throw new InvalidArgumentException('INVALID_CONTACT_EXTENSION_LINK');
        }
    }

    private static function validateValue(mixed $value, int $depth): void
    {
        if ($depth > 10 || is_object($value) || is_resource($value) || (is_float($value) && ! is_finite($value))) {
            throw new InvalidArgumentException('INVALID_CONTACT_EXTENSION_RESULT');
        }
        if (is_array($value)) {
            if (count($value) > 500) {
                throw new InvalidArgumentException('CONTACT_EXTENSION_RESULT_TOO_LARGE');
            }
            foreach ($value as $item) {
                self::validateValue($item, $depth + 1);
            }
        }
    }
}
