<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Date personnelle (naissance) chiffrée au repos.
 *
 * @implements CastsAttributes<CarbonImmutable, CarbonImmutable|string>
 */
class DateChiffree implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse(Crypt::decryptString($value));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::encryptString(CarbonImmutable::parse($value)->toDateString());
    }
}
