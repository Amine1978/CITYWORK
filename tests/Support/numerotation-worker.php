<?php

/*
| Processus de test de la numérotation concurrente : démarre l'application et
| attribue N numéros de facture pour l'année 2099, un par transaction, en les
| affichant un par ligne. Lancé en plusieurs exemplaires simultanés par
| tests/Feature/Facturation/NumerotationTest.php.
*/

use App\Enums\TypeDocument;
use App\Services\Numerotation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$n = (int) ($argv[1] ?? 10);
$numerotation = $app->make(Numerotation::class);
$date = CarbonImmutable::create(2099, 6, 1);

try {
    for ($i = 0; $i < $n; $i++) {
        echo DB::transaction(function () use ($numerotation, $date) {
            $numero = $numerotation->suivant(TypeDocument::Facture, $date);
            usleep(random_int(0, 2000)); // Tient le verrou un instant, comme une vraie émission.

            return $numero;
        }), PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
}
