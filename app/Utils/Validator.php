<?php

declare(strict_types=1);

namespace App\Utils;

class Validator
{
    public static function cleanString(?string $value, int $maxLength = 255): string
    {
        $trimmed = trim((string)$value);
        return mb_substr($trimmed, 0, $maxLength);
    }

    public static function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isPositiveInt(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    public static function isNonNegativeInt(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false;
    }

    public static function isNonNegativeFloat(mixed $value): bool
    {
        return is_numeric($value) && (float)$value >= 0;
    }
}
