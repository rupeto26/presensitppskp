<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class FaceMatcher implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->isDescriptor($value)) {
            $fail('Deskriptor wajah harus berisi tepat 128 angka.');
        }
    }

    public function isDescriptor(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) !== 128) {
            return false;
        }

        foreach ($value as $number) {
            if ((! is_int($number) && ! is_float($number)) || ! is_finite($number)) {
                return false;
            }
        }

        return true;
    }

    public function distance(array $input, array $reference): float
    {
        $sum = 0.0;

        foreach ($input as $index => $number) {
            $sum += ($number - $reference[$index]) ** 2;
        }

        return sqrt($sum);
    }
}
