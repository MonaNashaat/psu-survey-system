<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AcademicYear implements ValidationRule
{
    public const MESSAGE = 'أدخل عامين متتاليين بالصيغة 2026/2027.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || self::normalize($value) === null) {
            $fail(self::MESSAGE);
        }
    }

    public static function normalize(string $value): ?string
    {
        if (!preg_match('/^\s*([0-9]{4}) *[\/-] *([0-9]{4})\s*$/D', $value, $years)
            || (int) $years[2] !== (int) $years[1] + 1) {
            return null;
        }

        return $years[1] . '/' . $years[2];
    }
}
