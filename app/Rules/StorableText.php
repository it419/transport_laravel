<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Text the legacy tables can hold. They use MySQL utf8 (3 bytes per character), which silently turns emoji and
 * other 4-byte characters into "????". Gurmukhi, Devanagari, ₹ and curly quotes are fine.
 */
class StorableText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            $fail('The :attribute can’t contain emoji or similar symbols; the database would turn them into ????.');
        }
    }
}
