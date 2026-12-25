<?php

namespace App\Services\Paiement;

final class Initiation
{
    public function __construct(public readonly string $url, public readonly string $reference) {}
}
