<?php

namespace App\Livewire\Centre;

use App\Livewire\Forms\CentreForm;
use App\Livewire\Forms\ParametresForm;
use App\Models\Centre;
use App\Services\Messagerie;
use App\Services\Mobile\Messager;
use App\Services\PaiementsEnLigne;
use App\Support\ImageSignature;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Page Paramètres : un formulaire unique réparti en onglets (centre, facturation, contrats,
 * réservations, relances, trésorerie, e-mail), plus les liens vers la charte, les modèles
 * de documents et le plan comptable.
 */
#[Title('Paramètres')]
class EditCentre extends Component
{
    use WithFileUploads;

    /** Onglets de la page, avec leur icône. */
    public const ONGLETS = [
        'centre' => 'building-storefront',
        'facturation' => 'document-currency-euro',
        'contrats' => 'document-check',
        'dossier' => 'folder-open',
        'reservations' => 'calendar-days',
        'relances' => 'bell-alert',
        'tresorerie' => 'banknotes',
        'direction' => 'chart-bar-square',
        'messagerie' => 'envelope',
    ];

    /** Champs de chaque onglet (pour signaler un onglet en erreur). */
    private const CHAMPS = [
        'centre' => ['form.nom', 'form.representant_legal', 'form.matricule_fiscal', 'form.adresse', 'form.telephone', 'form.email', 'form.horaires', 'form.infos', 'form.filiales', 'signature'],
        'facturation' => ['form.modele_facture', 'form.facturation_memoire', 'parametres.tva', 'parametres.timbre', 'parametres.echeance_jours', 'parametres.devis_validite_jours', 'parametres.compte_client_prefixe'],
        'contrats' => ['parametres.alerte_renouvellement_jours', 'parametres.preavis_mois', 'parametres.ville', 'parametres.signature'],
        'dossier' => ['parametres.dossier_alerte_jours', 'parametres.dossier_relance_automatique', 'parametres.dossier_relance_jours'],
        'reservations' => ['form.annulation', 'parametres.matin', 'parametres.apres_midi', 'parametres.salles', 'parametres.flex'],
        'relances' => ['form.avis', 'parametres.avis_heure', 'parametres.relances'],
        'tresorerie' => ['form.cheque_retard_jours', 'form.retenues', 'parametres.paiement_actif', 'parametres.paiement_lien_emails', 'parametres.paiement_validite_jours'],
        'direction' => ['parametres.rapport_direction'],
        'messagerie' => ['testDestinataire'],
    ];

    #[Url(except: 'centre')]
    public string $onglet = 'centre';

    public CentreForm $form;

    public ParametresForm $parametres;

    /** Signature du représentant tracée (data URI PNG), envoyée par le pavé de signature. */
    public string $signatureTracee = '';

    /** @var TemporaryUploadedFile|null */
    public $signatureFichier = null;

    public string $testDestinataire = '';

    public function mount(): void
    {
        $centre = Centre::current()->load('filiales');
        $this->authorize('update', $centre);
        $this->form->fill($centre);
        $this->parametres->charger();
        if (! array_key_exists($this->onglet, self::ONGLETS)) {
            $this->onglet = 'centre';
        }
        $this->testDestinataire = (string) auth()->user()?->email;
    }

    /**
     * Envoie un e-mail de test immédiatement (hors file d'attente) pour vérifier le SMTP.
     */
    public function envoyerTest(Messagerie $messagerie): void
    {
        $this->authorize('update', Centre::current());
        $this->validate(['testDestinataire' => ['required', 'email:rfc', 'max:190']], [], ['testDestinataire' => __('messagerie.fields.destinataire')]);

        $cle = 'mail-test:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->dispatch('toast', type: 'warning', title: __('messagerie.failed_title'), message: __('messagerie.throttled'));

            return;
        }
        RateLimiter::hit($cle, 60);

        try {
            $messagerie->envoyerTest($this->testDestinataire, auth()->user());
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', title: __('messagerie.failed_title'), message: $e->getMessage());

            return;
        }

        $this->dispatch('toast', type: 'success', title: __('messagerie.sent_title'), message: __('messagerie.sent_text', ['email' => $this->testDestinataire]));
    }

    public function addInfo(): void
    {
        if (count($this->form->infos) < 30) {
            $this->form->infos[] = ['cle' => '', 'valeur' => ''];
        }
    }

    public function removeInfo(int $index): void
    {
        unset($this->form->infos[$index]);
        $this->form->infos = array_values($this->form->infos);
    }

    public function addFiliale(): void
    {
        if (count($this->form->filiales) < 30) {
            $this->form->filiales[] = ['id' => null, 'nom' => '', 'adresse' => '', 'telephone' => '', 'email' => ''];
        }
    }

    public function removeFiliale(int $index): void
    {
        unset($this->form->filiales[$index]);
        $this->form->filiales = array_values($this->form->filiales);
    }

    public function save(): void
    {
        $centre = Centre::current();
        $this->authorize('update', $centre);

        try {
            $this->parametres->validate();
            $this->form->save($centre);
        } catch (ValidationException $e) {
            $this->allerALErreur(array_keys($e->errors()));

            throw $e;
        }
        $this->parametres->save($centre);
        $this->form->fill($centre->refresh()->load('filiales'));
        $this->parametres->charger();

        $this->dispatch('toast', type: 'success', title: __('centre.saved_title'), message: __('centre.saved_text'));
    }

    /**
     * Onglets qui contiennent une erreur de saisie.
     *
     * @param  list<string>  $cles
     * @return list<string>
     */
    public static function ongletsEnErreur(array $cles): array
    {
        $onglets = [];
        foreach (self::CHAMPS as $onglet => $prefixes) {
            foreach ($cles as $cle) {
                foreach ($prefixes as $prefixe) {
                    if (str_starts_with($cle, $prefixe)) {
                        $onglets[] = $onglet;

                        continue 3;
                    }
                }
            }
        }

        return $onglets;
    }

    /**
     * @param  list<string>  $cles
     */
    private function allerALErreur(array $cles): void
    {
        $onglets = self::ongletsEnErreur($cles);
        if ($onglets !== [] && ! in_array($this->onglet, $onglets, true)) {
            $this->onglet = $onglets[0];
        }
    }

    /**
     * Enregistre la signature du représentant (tracée ou téléversée), réencodée en PNG transparent.
     */
    public function enregistrerSignature(): void
    {
        $centre = Centre::current();
        $this->authorize('update', $centre);
        try {
            if ($this->signatureFichier !== null) {
                $this->validate(['signatureFichier' => ['image', 'mimes:png,jpg,jpeg', 'max:2048']], [], ['signatureFichier' => __('signatures.centre.title')]);
                $png = ImageSignature::normaliser((string) file_get_contents($this->signatureFichier->getRealPath()), true);
            } else {
                $png = ImageSignature::depuisDataUri($this->signatureTracee);
            }
        } catch (InvalidArgumentException $e) {
            $this->addError('signatureTracee', $e->getMessage());

            return;
        }

        $chemin = 'centre/signature-representant.png';
        Storage::disk('local')->put($chemin, $png);
        $centre->update(['signature_representant' => $chemin]);
        activity('parametres')->performedOn($centre)->log('Signature du représentant enregistrée');
        $this->reset(['signatureTracee', 'signatureFichier']);
        $this->resetErrorBag('signatureTracee');
        $this->dispatch('signature-enregistree');
        $this->dispatch('toast', type: 'success', title: __('signatures.centre.saved'));
    }

    public function updatedSignatureFichier(): void
    {
        $this->enregistrerSignature();
    }

    public function retirerSignature(): void
    {
        $centre = Centre::current();
        $this->authorize('update', $centre);
        if ($centre->signature_representant) {
            Storage::disk('local')->delete($centre->signature_representant);
        }
        $centre->update(['signature_representant' => null]);
        activity('parametres')->performedOn($centre)->log('Signature du représentant retirée');
        $this->dispatch('toast', type: 'success', title: __('signatures.centre.removed'));
    }

    public function render(): View
    {
        $chemin = Centre::current()->signature_representant;

        return view('livewire.centre.edit-centre', [
            'ongletsEnErreur' => self::ongletsEnErreur($this->getErrorBag()->keys()),
            'mail' => app(Messagerie::class)->configuration(),
            'paiement' => ['nom' => app(PaiementsEnLigne::class)->nomPrestataire(), 'pret' => app(PaiementsEnLigne::class)->prestataire()->pret()],
            'mobile' => collect([Messager::SMS, Messager::WHATSAPP])
                ->mapWithKeys(fn (string $c) => [$c => [app(Messager::class)->fournisseur($c), app(Messager::class)->pret($c)]])->all(),
            'elfatoora' => [
                'actif' => (bool) config('citywork.elfatoora.actif'),
                'mode' => in_array(config('citywork.elfatoora.mode'), ['simulation', 'test', 'production'], true) ? (string) config('citywork.elfatoora.mode') : 'simulation',
                'identifiants' => filled(config('citywork.elfatoora.login')) && filled(config('citywork.elfatoora.password')),
                'certificat' => filled(config('citywork.elfatoora.certificat')),
            ],
            'signatureCentre' => $chemin && Storage::disk('local')->exists($chemin) ? ImageSignature::dataUri((string) Storage::disk('local')->get($chemin)) : null,
        ]);
    }
}
