<?php

namespace App\Rules;

use App\Support\Cuit;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCuit implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Cuit::isValid($value)) {
            $fail('El :attribute no es un CUIT válido.');
        }
    }
}
