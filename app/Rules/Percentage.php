<?php

namespace App\Rules;

use App\Support\Percent;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Percentage implements ValidationRule
{
    public function __construct(private readonly int $maxBasisPoints = 10000) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $bp = is_scalar($value) ? Percent::tryParse((string) $value) : null;

        if ($bp === null || $bp > $this->maxBasisPoints) {
            $fail('validation.percentage')->translate(['max' => Percent::format($this->maxBasisPoints)]);
        }
    }
}
