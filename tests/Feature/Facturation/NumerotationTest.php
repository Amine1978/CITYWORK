<?php

use App\Enums\TypeDocument;
use App\Services\Numerotation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->numerotation = app(Numerotation::class);
});

function numero(TypeDocument $type, string $date): string
{
    return DB::transaction(fn () => app(Numerotation::class)->suivant($type, CarbonImmutable::parse($date)));
}

it('numérote FA, DV et AV sur quatre chiffres, avec un compteur par type', function () {
    expect(numero(TypeDocument::Facture, '2027-01-05'))->toBe('FA-2027-0001')
        ->and(numero(TypeDocument::Facture, '2027-02-10'))->toBe('FA-2027-0002')
        ->and(numero(TypeDocument::Devis, '2027-02-10'))->toBe('DV-2027-0001')
        ->and(numero(TypeDocument::Avoir, '2027-02-10'))->toBe('AV-2027-0001')
        ->and(numero(TypeDocument::Facture, '2027-03-01'))->toBe('FA-2027-0003');
});

it('repart à 1 chaque année', function () {
    numero(TypeDocument::Facture, '2027-12-31');
    numero(TypeDocument::Facture, '2027-12-31');

    expect(numero(TypeDocument::Facture, '2028-01-01'))->toBe('FA-2028-0001')
        ->and(numero(TypeDocument::Facture, '2027-12-31'))->toBe('FA-2027-0003');
});

it('ne perd aucun numéro quand la création de la pièce échoue', function () {
    numero(TypeDocument::Facture, '2027-01-05');

    try {
        DB::transaction(function () {
            app(Numerotation::class)->suivant(TypeDocument::Facture, CarbonImmutable::parse('2027-01-05'));
            throw new RuntimeException('Échec de l’émission');
        });
    } catch (RuntimeException) {
    }

    expect(numero(TypeDocument::Facture, '2027-01-05'))->toBe('FA-2027-0002');
});

it('refuse d’attribuer un numéro hors transaction', function () {
    // RefreshDatabase ouvre une transaction : on la ferme le temps du test.
    $niveau = DB::transactionLevel();
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    try {
        expect(fn () => $this->numerotation->suivant(TypeDocument::Facture, CarbonImmutable::parse('2027-01-05')))
            ->toThrow(LogicException::class);
    } finally {
        while (DB::transactionLevel() < $niveau) {
            DB::beginTransaction();
        }
    }
});

it('ne produit ni doublon ni trou avec des émissions simultanées', function () {
    // Connexion séparée (validation immédiate) pour nettoyer le compteur de 2099 :
    // les processus ne voient pas la transaction du test.
    config(['database.connections.nettoyage' => config('database.connections.mysql')]);
    $nettoyer = fn () => DB::connection('nettoyage')->table('document_sequences')->where('annee', 2099)->delete();
    $nettoyer();

    $env = [
        'APP_ENV' => 'testing',
        'DB_DATABASE' => config('database.connections.mysql.database'),
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ];
    $workers = 4;
    $parWorker = 15;

    try {
        $processes = [];
        for ($i = 0; $i < $workers; $i++) {
            $p = new Process([PHP_BINARY, base_path('tests/Support/numerotation-worker.php'), (string) $parWorker], base_path(), $env, null, 120);
            $p->start();
            $processes[] = $p;
        }

        $numeros = [];
        foreach ($processes as $p) {
            $p->wait();
            expect($p->getExitCode())->toBe(0, $p->getErrorOutput());
            $lignes = array_filter(explode(PHP_EOL, trim($p->getOutput())));
            $numeros = [...$numeros, ...$lignes];
        }
    } finally {
        $nettoyer();
    }

    $attendus = array_map(fn (int $n) => sprintf('FA-2099-%04d', $n), range(1, $workers * $parWorker));
    sort($numeros);

    expect($numeros)->toHaveCount($workers * $parWorker)
        ->and(array_unique($numeros))->toHaveCount($workers * $parWorker)
        ->and($numeros)->toBe($attendus);
});
