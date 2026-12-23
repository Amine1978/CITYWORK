<?php

namespace App\Services\ElFatoora;

use App\Enums\StatutElFatoora;
use App\Jobs\EnvoyerElFatoora;
use App\Models\Avoir;
use App\Models\Facture;
use App\Models\FactureElectronique;
use App\Services\ElFatoora\Canal\Canal;
use App\Services\ElFatoora\Canal\CanalSimulation;
use App\Services\ElFatoora\Canal\CanalWebService;
use App\Services\ElFatoora\Signature\Certificat;
use App\Services\ElFatoora\Signature\XadesSignataire;
use Carbon\CarbonImmutable;
use DomainException;
use DOMDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Circuit El Fatoora d'une facture ou d'un avoir : XML TEIF, signature (certificat .p12 ou
 * clé USB hors application puis import), dépôt chez TTN, consultation du résultat.
 * Les mémoires de règlement ne sont jamais transmis : seules les factures et les avoirs le sont.
 */
class ElFatoora
{
    public function __construct(
        private readonly TeifBuilder $teif,
        private readonly ValidateurTeif $validateur,
        private readonly XadesSignataire $signataire,
    ) {}

    public function actif(): bool
    {
        return (bool) config('citywork.elfatoora.actif');
    }

    public function mode(): string
    {
        $mode = (string) config('citywork.elfatoora.mode');

        return in_array($mode, ['simulation', 'test', 'production'], true) ? $mode : 'simulation';
    }

    public function simulation(): bool
    {
        return $this->mode() === 'simulation';
    }

    public function canal(): Canal
    {
        return $this->simulation() ? app(CanalSimulation::class) : app(CanalWebService::class);
    }

    /**
     * Certificat de signature disponible dans l'application (null : signature hors application).
     */
    public function certificat(): ?Certificat
    {
        if ($this->simulation()) {
            return Certificat::simulation();
        }
        $chemin = (string) config('citywork.elfatoora.certificat');
        if ($chemin === '') {
            return null;
        }
        $contenu = is_file($chemin) ? file_get_contents($chemin) : Storage::disk('local')->get($chemin);
        if (! is_string($contenu) || $contenu === '') {
            throw new DomainException(__('elfatoora.problemes.certificat', ['erreur' => $chemin]));
        }

        return Certificat::depuisP12($contenu, (string) config('citywork.elfatoora.certificat_mot_de_passe'));
    }

    /**
     * Suivi de la pièce, créé à l'émission ; l'envoi part après la validation de la transaction
     * (immédiatement en simulation, par la file d'attente sinon).
     */
    public function planifier(Facture|Avoir $piece): ?FactureElectronique
    {
        if (! $this->actif() || ($piece instanceof Facture && $piece->estMemoire())) {
            return null;
        }
        $suivi = FactureElectronique::query()->firstOrCreate(
            $piece instanceof Facture ? ['facture_id' => $piece->id] : ['avoir_id' => $piece->id],
            ['numero' => $piece->numero, 'statut' => StatutElFatoora::EnAttente, 'mode' => $this->mode()],
        );
        $id = $suivi->id;
        if ($this->simulation()) {
            DB::afterCommit(fn () => EnvoyerElFatoora::dispatchSync($id));
        } else {
            EnvoyerElFatoora::dispatch($id)->afterCommit();
        }

        return $suivi;
    }

    /**
     * Prépare (si besoin), signe et dépose la pièce ; en simulation, le résultat est immédiat.
     */
    public function envoyer(FactureElectronique $suivi): FactureElectronique
    {
        $suivi->loadMissing(['facture', 'avoir']);
        if (in_array($suivi->statut, [StatutElFatoora::Validee, StatutElFatoora::Envoyee], true)) {
            return $suivi;
        }
        if (in_array($suivi->statut, [StatutElFatoora::ACompleter, StatutElFatoora::Rejetee], true)
            || $suivi->xml === null || $suivi->statut === StatutElFatoora::ASigner || $suivi->mode !== $this->mode()) {
            $this->preparer($suivi);
        }
        if (! in_array($suivi->statut, [StatutElFatoora::EnAttente, StatutElFatoora::Erreur], true)) {
            return $suivi; // à compléter ou à signer : une action est attendue
        }

        try {
            $suivi->id_depot = $this->canal()->deposer($suivi, (string) $suivi->xml);
            $suivi->fill(['statut' => StatutElFatoora::Envoyee, 'envoyee_le' => now(), 'erreurs' => null]);
            $suivi->tentatives++;
            $suivi->save();
            $this->journal($suivi, 'déposée chez TTN');
        } catch (Throwable $e) {
            $suivi->tentatives++;
            $suivi->fill(['statut' => StatutElFatoora::Erreur, 'erreurs' => [$e->getMessage()]])->save();

            return $suivi;
        }

        return $this->simulation() ? $this->consulter($suivi) : $suivi;
    }

    /**
     * Construit le XML et le signe ; sans certificat, la pièce attend la signature (clé USB).
     */
    public function preparer(FactureElectronique $suivi): void
    {
        $suivi->mode = $this->mode();
        try {
            $xml = $suivi->avoir_id ? $this->teif->avoir($suivi->avoir()->firstOrFail()) : $this->teif->facture($suivi->facture()->firstOrFail());
        } catch (TeifIncomplet $e) {
            $suivi->fill(['statut' => StatutElFatoora::ACompleter, 'erreurs' => $e->problemes, 'xml' => null])->save();

            return;
        }
        if ($erreurs = $this->validateur->erreurs($xml)) {
            $suivi->fill(['statut' => StatutElFatoora::ACompleter, 'xml' => null, 'erreurs' => array_map(
                fn (string $e) => __('elfatoora.problemes.xsd', ['erreur' => $e]), $erreurs,
            )])->save();

            return;
        }

        try {
            $certificat = $this->certificat();
        } catch (Throwable $e) {
            $suivi->fill(['statut' => StatutElFatoora::Erreur, 'xml' => $xml, 'erreurs' => [__('elfatoora.problemes.certificat', ['erreur' => $e->getMessage()])]])->save();

            return;
        }
        $suivi->fill($certificat
            ? ['statut' => StatutElFatoora::EnAttente, 'xml' => $this->signataire->signer($xml, $certificat), 'erreurs' => null]
            : ['statut' => StatutElFatoora::ASigner, 'xml' => $xml, 'erreurs' => null]
        )->save();
    }

    /**
     * Interroge TTN sur une pièce déposée.
     */
    public function consulter(FactureElectronique $suivi): FactureElectronique
    {
        if ($suivi->statut !== StatutElFatoora::Envoyee) {
            return $suivi;
        }
        try {
            $resultat = $this->canal()->consulter($suivi);
        } catch (Throwable $e) {
            $suivi->fill(['consultee_le' => now(), 'erreurs' => [$e->getMessage()]])->save();

            return $suivi;
        }
        $suivi->consultee_le = CarbonImmutable::now();
        if ($resultat === null) {
            $suivi->save();
        } elseif ($resultat->valide) {
            $suivi->fill([
                'statut' => StatutElFatoora::Validee, 'reference_ttn' => $resultat->reference, 'reference_date' => $resultat->date ?? now(),
                'qr_code' => $resultat->qr, 'xml_ttn' => $resultat->xml, 'validee_le' => now(), 'erreurs' => null,
            ])->save();
            $this->journal($suivi, 'validée par TTN ('.$resultat->reference.')');
        } else {
            $suivi->fill(['statut' => StatutElFatoora::Rejetee, 'erreurs' => $resultat->erreurs])->save();
            $this->journal($suivi, 'rejetée par TTN');
        }

        return $suivi;
    }

    /**
     * Import du XML signé hors application (clé USB) : même pièce, signature SigFrs valide.
     */
    public function importerSigne(FactureElectronique $suivi, string $xml): FactureElectronique
    {
        $doc = new DOMDocument;
        $numero = trim($xml) !== '' && @$doc->loadXML($xml) ? trim((string) $doc->getElementsByTagName('DocumentIdentifier')->item(0)?->textContent) : '';
        $anomalies = $numero === $suivi->numero ? $this->signataire->verifier($xml) : ['pièce'];
        if ($anomalies !== []) {
            throw new DomainException(__('elfatoora.problemes.signature', ['numero' => $suivi->numero]).' ('.implode(', ', $anomalies).')');
        }
        if ($erreurs = $this->validateur->erreurs($xml)) {
            throw new DomainException(__('elfatoora.problemes.xsd', ['erreur' => $erreurs[0]]));
        }
        $suivi->fill(['statut' => StatutElFatoora::EnAttente, 'xml' => $xml, 'erreurs' => null, 'mode' => $this->mode()])->save();
        $this->journal($suivi, 'XML signé importé');

        return $this->envoyer($suivi);
    }

    private function journal(FactureElectronique $suivi, string $evenement): void
    {
        $sujet = $suivi->avoir_id ? $suivi->avoir : $suivi->facture;
        if ($sujet) {
            activity('elfatoora')->performedOn($sujet)->withProperties(['mode' => $suivi->mode, 'statut' => $suivi->statut->value])
                ->log('El Fatoora : '.$suivi->numero.' '.$evenement);
        }
    }
}
