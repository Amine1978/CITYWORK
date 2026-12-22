<?php

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

it('convertit entre millimes et Money et refuse les flottants', function () {
    $cast = new MoneyCast;
    $model = new class extends Model {};

    expect($cast->get($model, 'prix', 1500, [])->millimes)->toBe(1500)
        ->and($cast->get($model, 'prix', null, []))->toBeNull()
        ->and($cast->set($model, 'prix', Money::parse('12,5'), []))->toBe(12_500)
        ->and($cast->set($model, 'prix', '7,25', []))->toBe(7_250)
        ->and($cast->set($model, 'prix', 42, []))->toBe(42);

    $cast->set($model, 'prix', 12.5, []);
})->throws(InvalidArgumentException::class);
