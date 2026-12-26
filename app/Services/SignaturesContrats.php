<?php

namespace App\Services;

use App\Mail\CodeSignatureMail;
use App\Mail\ContratASignerMail;
use App\Mail\ContratSigneMail;
use App\Models\Avenant;
use App\Models\Centre;
use App\Models\Contrat;
use App\Models\SignatureContrat;
use App\Services\Documents\PdfRenderer;
use App\Support\Actes;
use App\Support\ImageSignature;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Signature électronique simple des contrats :
 *
 * 1. envoi : le texte du contrat est figé (données, HTML et empreinte SHA-256), un lien
 *    personnel est envoyé par e-mail (jeton aléatoire, seule son empreinte est stockée) ;
 * 2. le signataire confirme son adresse par un code à usage unique (haché, durée et
 *    tentatives limitées) ;
 * 3. signature : image tracée ou saisie, signature enregistrée du représentant du centre,
 *    PDF scellé (contrat signé + certificat de preuve) dont l'empreinte est conservée ;
 *    le PDF est envoyé au client, copie au centre.
 *
 * Chaque étape est inscrite au journal de preuve de la demande et au journal d'audit.
 */
class SignaturesContrats
{
    public function __construct(private readonly PdfRenderer $pdf) {}

    /**
     * Envoie le contrat pour signature (annule une demande encore ouverte).
     *
     * @return array{0: SignatureContrat, 1: string} la demande et le jeton (pour le lien)
     */
    public function envoyer(Contrat $contrat, ?string $email = null): array
    {
        $contrat->loadMissing('client');
        $email = trim((string) ($email ?: $contrat->client->email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException(__('signatures.errors.no_email'));
        }
        if ($contrat->signatures()->where('statut', SignatureContrat::SIGNEE)->exists()) {
            throw new DomainException(__('signatures.errors.already_signed'));
        }

        return $this->ouvrir($contrat, null, $email);
    }

    /**
     * Envoie un avenant pour signature : une fois signé, il s'applique au contrat.
     *
     * @return array{0: SignatureContrat, 1: string}
     */
    public function envoyerAvenant(Avenant $avenant, ?string $email = null): array
    {
        $avenant->loadMissing('contrat.client');
        $email = trim((string) ($email ?: $avenant->contrat->client->email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException(__('signatures.errors.no_email'));
        }
        if (! in_array($avenant->statut, [Avenant::BROUILLON, Avenant::ENVOYE], true)) {
            throw new DomainException(__('avenants.errors.deja_traite'));
        }

        $resultat = $this->ouvrir($avenant->contrat, $avenant, $email);
        $avenant->update(['statut' => Avenant::ENVOYE]);

        return $resultat;
    }

    /**
     * @return array{0: SignatureContrat, 1: string}
     */
    private function ouvrir(Contrat $contrat, ?Avenant $avenant, string $email): array
    {
        [$signature, $jeton] = DB::transaction(function () use ($contrat, $avenant, $email) {
            ($avenant ? $avenant->signatures() : $contrat->signatures())->where('statut', SignatureContrat::ENVOYEE)->update(['statut' => SignatureContrat::ANNULEE]);
            $acte = $avenant ? Actes::avenant($avenant) : Actes::contrat($contrat);
            $html = view('documents.actes.contrat', ['acte' => $acte])->render();
            $jeton = Str::random(48);

            $signature = SignatureContrat::query()->create([
                'contrat_id' => $contrat->id,
                'avenant_id' => $avenant?->id,
                'statut' => SignatureContrat::ENVOYEE,
                'token_hash' => hash('sha256', $jeton),
                'expire_le' => CarbonImmutable::now()->addDays((int) config('citywork.signature.lien_jours')),
                'email' => $email,
                'envoyee_le' => CarbonImmutable::now(),
                'acte' => $acte,
                'document_html' => $html,
                'document_hash' => hash('sha256', $html),
                'journal' => [],
                'cree_par' => auth()->id(),
            ]);
            $this->noter($signature, 'envoyee', __('signatures.log.sent_to', ['email' => $email]));

            return [$signature, $jeton];
        });

        Mail::to($email)->send(new ContratASignerMail($signature, route('signature.show', $jeton)));
        activity('signatures')->performedOn($contrat)->withProperties(['email' => $email, 'avenant' => $avenant?->id])
            ->log($avenant ? 'Avenant envoyé pour signature' : 'Contrat envoyé pour signature');

        return [$signature, $jeton];
    }

    /**
     * Renvoie l'invitation avec un nouveau lien (l'ancien ne fonctionne plus) et prolonge le délai.
     */
    public function relancer(SignatureContrat $signature): string
    {
        if ($signature->statut !== SignatureContrat::ENVOYEE) {
            throw new DomainException(__('signatures.errors.not_pending'));
        }
        $jeton = Str::random(48);
        $signature->update([
            'token_hash' => hash('sha256', $jeton),
            'expire_le' => CarbonImmutable::now()->addDays((int) config('citywork.signature.lien_jours')),
            'relances' => $signature->relances + 1,
            'code_hash' => null,
            'code_expire_le' => null,
        ]);
        $this->noter($signature, 'relancee', __('signatures.log.sent_to', ['email' => $signature->email]));
        Mail::to($signature->email)->send(new ContratASignerMail($signature, route('signature.show', $jeton)));
        activity('signatures')->performedOn($signature->contrat)->log('Signature relancée');

        return $jeton;
    }

    public function annuler(SignatureContrat $signature): void
    {
        if ($signature->statut !== SignatureContrat::ENVOYEE) {
            throw new DomainException(__('signatures.errors.not_pending'));
        }
        $signature->update(['statut' => SignatureContrat::ANNULEE]);
        $this->noter($signature, 'annulee');
        if ($signature->avenant_id !== null) {
            Avenant::query()->whereKey($signature->avenant_id)->where('statut', Avenant::ENVOYE)->update(['statut' => Avenant::BROUILLON]);
        }
        activity('signatures')->performedOn($signature->contrat)->log('Demande de signature annulée');
    }

    /**
     * Ouverture du lien (notée une fois par heure au plus).
     */
    public function ouverte(SignatureContrat $signature, ?string $ip): void
    {
        $derniere = collect($signature->journal ?? [])->last(fn ($e) => $e['evenement'] === 'ouverte');
        if (! $derniere || CarbonImmutable::parse($derniere['le'])->addHour()->isPast()) {
            $this->noter($signature, 'ouverte', null, $ip);
        }
    }

    /**
     * Envoie un code de confirmation à l'adresse du signataire.
     */
    public function envoyerCode(SignatureContrat $signature, ?string $ip): void
    {
        $this->assertOuverte($signature);
        $delai = (int) config('citywork.signature.code_delai_secondes');
        if ($signature->code_envoye_le && $signature->code_envoye_le->addSeconds($delai)->isFuture()) {
            throw new DomainException(__('signatures.errors.code_wait', ['secondes' => (int) ceil(CarbonImmutable::now()->diffInSeconds($signature->code_envoye_le->addSeconds($delai)))]));
        }
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $signature->update([
            'code_hash' => Hash::make($code),
            'code_expire_le' => CarbonImmutable::now()->addMinutes((int) config('citywork.signature.code_minutes')),
            'code_envoye_le' => CarbonImmutable::now(),
            'code_tentatives' => 0,
        ]);
        $this->noter($signature, 'code_envoye', self::masquer($signature->email), $ip);
        Mail::to($signature->email)->send(new CodeSignatureMail($code, (string) $signature->acte['title']));
    }

    /**
     * Signe : contrôle du code, image de signature, PDF scellé, e-mails.
     *
     * @param  array{nom: string, qualite?: string|null, code: string, image: string, mode: string, ip?: string|null, user_agent?: string|null}  $donnees
     */
    public function signer(SignatureContrat $signature, array $donnees): SignatureContrat
    {
        // L'image est contrôlée avant de consommer le code.
        $png = ImageSignature::depuisDataUri($donnees['image']);

        // Vérification du code dans sa propre transaction : une tentative erronée reste comptée.
        $erreur = DB::transaction(function () use ($signature, $donnees) {
            /** @var SignatureContrat $s */
            $s = SignatureContrat::query()->withoutGlobalScopes()->whereKey($signature->id)->lockForUpdate()->firstOrFail();
            $this->assertOuverte($s);

            return $this->verifierCode($s, $donnees['code'], $donnees['ip'] ?? null);
        });
        if ($erreur !== null) {
            throw new DomainException($erreur);
        }

        $signature = DB::transaction(function () use ($signature, $donnees, $png) {
            /** @var SignatureContrat $s */
            $s = SignatureContrat::query()->withoutGlobalScopes()->whereKey($signature->id)->lockForUpdate()->firstOrFail();
            $this->assertOuverte($s);

            $dossier = 'signatures/'.$s->id;
            Storage::disk('local')->put($dossier.'/client.png', $png);

            $le = CarbonImmutable::now();
            $s->fill([
                'statut' => SignatureContrat::SIGNEE,
                'signee_le' => $le,
                'signataire_nom' => trim($donnees['nom']),
                'signataire_qualite' => filled($donnees['qualite'] ?? null) ? trim((string) $donnees['qualite']) : null,
                'signature_mode' => $donnees['mode'] === 'saisie' ? 'saisie' : 'trace',
                'signature_chemin' => $dossier.'/client.png',
                'ip' => $donnees['ip'] ?? null,
                'user_agent' => Str::limit((string) ($donnees['user_agent'] ?? ''), 250, ''),
                'code_hash' => null,
            ]);
            $this->noter($s, 'signee', $s->signataire_nom, $donnees['ip'] ?? null, false);

            $pdf = $this->pdf->contenu('documents.actes.contrat', [
                'acte' => $s->acte,
                'signatures' => $this->signaturesPourDocument($s, $png),
                'preuve' => $this->preuve($s),
            ], (string) $s->acte['title']);
            Storage::disk('local')->put($dossier.'/contrat-signe.pdf', $pdf);
            $s->fill(['pdf_chemin' => $dossier.'/contrat-signe.pdf', 'pdf_hash' => hash('sha256', $pdf)])->save();

            return $s;
        });

        $mail = new ContratSigneMail($signature, $this->nomFichier($signature));
        $centre = Centre::current();
        Mail::to($signature->email)->cc(filled($centre->email) ? [(string) $centre->email] : [])->send($mail);
        activity('signatures')->performedOn($signature->contrat)
            ->withProperties(['signataire' => $signature->signataire_nom, 'pdf_hash' => $signature->pdf_hash])
            ->log($signature->avenant_id ? 'Avenant signé électroniquement' : 'Contrat signé électroniquement');

        // Avenant signé : ses nouvelles conditions s'appliquent au contrat.
        if ($signature->avenant_id !== null) {
            $avenant = Avenant::query()->withoutGlobalScopes()->find($signature->avenant_id);
            if ($avenant !== null) {
                app(Avenants::class)->apresSignature($avenant);
            }
        }

        return $signature;
    }

    public function nomFichier(SignatureContrat $signature): string
    {
        if ($signature->avenant_id !== null) {
            $avenant = Avenant::query()->withoutGlobalScopes()->findOrFail($signature->avenant_id);

            return Actes::nomFichierAvenant($avenant).'-signe';
        }

        return Actes::nomFichier($signature->contrat, 'contrat').'-signe';
    }

    public function pdf(SignatureContrat $signature): string
    {
        if (! $signature->estSignee() || ! $signature->pdf_chemin) {
            throw new DomainException(__('signatures.errors.not_signed'));
        }

        return (string) Storage::disk('local')->get($signature->pdf_chemin);
    }

    /**
     * Données des cases de signature : client (image tracée) et centre (image enregistrée).
     *
     * @return array{centre: array{image: string|null, le: string}, client: array{image: string, nom: string, qualite: string|null, le: string}}
     */
    private function signaturesPourDocument(SignatureContrat $s, string $png): array
    {
        $le = ($s->signee_le ?? CarbonImmutable::now())->setTimezone((string) config('app.timezone'))->format('d/m/Y \à H:i');
        $centre = Centre::current();
        $imageCentre = $centre->signature_representant && Storage::disk('local')->exists($centre->signature_representant)
            ? ImageSignature::dataUri((string) Storage::disk('local')->get($centre->signature_representant))
            : null;

        return [
            'centre' => ['image' => $imageCentre, 'le' => $le],
            'client' => ['image' => ImageSignature::dataUri($png), 'nom' => (string) $s->signataire_nom, 'qualite' => $s->signataire_qualite, 'le' => $le],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function preuve(SignatureContrat $s): array
    {
        $tz = (string) config('app.timezone');

        return [
            'titre' => $s->acte['title'],
            'reference' => $s->acte['reference'],
            'document_hash' => $s->document_hash,
            'signataire' => $s->signataire_nom,
            'qualite' => $s->signataire_qualite,
            'email' => $s->email,
            'signee_le' => ($s->signee_le ?? CarbonImmutable::now())->setTimezone($tz)->format('d/m/Y H:i:s'),
            'ip' => $s->ip ?? '—',
            'user_agent' => $s->user_agent ?: '—',
            'mode' => __('signatures.modes.'.($s->signature_mode ?? 'trace')),
            'centre' => $s->acte['centre']['nom'],
            'representant' => $s->acte['centre']['representant'],
            'journal' => collect($s->journal ?? [])->map(fn ($e) => [
                'le' => CarbonImmutable::parse($e['le'])->setTimezone($tz)->format('d/m/Y H:i:s'),
                'evenement' => __('signatures.events.'.$e['evenement']),
                'detail' => implode(' · ', array_filter([$e['detail'] ?? null, ! empty($e['ip']) ? 'IP '.$e['ip'] : null])),
            ])->all(),
        ];
    }

    /**
     * Contrôle le code ; retourne le message d'erreur, ou null si le code est bon.
     */
    private function verifierCode(SignatureContrat $s, string $code, ?string $ip): ?string
    {
        $max = (int) config('citywork.signature.code_tentatives');
        if (! $s->code_hash || ! $s->code_expire_le || $s->code_expire_le->isPast()) {
            return __('signatures.errors.code_expired');
        }
        if ($s->code_tentatives >= $max) {
            return __('signatures.errors.code_locked');
        }
        if (! Hash::check(preg_replace('/\D/', '', $code) ?? '', $s->code_hash)) {
            $s->code_tentatives++;
            $this->noter($s, 'code_errone', null, $ip);
            $restant = $max - $s->code_tentatives;

            return $restant > 0 ? trans_choice('signatures.errors.code_wrong', $restant, ['count' => $restant]) : __('signatures.errors.code_locked');
        }
        $this->noter($s, 'code_valide', self::masquer($s->email), $ip);

        return null;
    }

    private function assertOuverte(SignatureContrat $s): void
    {
        if ($s->estSignee()) {
            throw new DomainException(__('signatures.errors.already_signed'));
        }
        if (! $s->estOuverte()) {
            throw new DomainException(__('signatures.errors.link_expired'));
        }
    }

    private function noter(SignatureContrat $s, string $evenement, ?string $detail = null, ?string $ip = null, bool $sauver = true): void
    {
        $journal = $s->journal ?? [];
        $journal[] = ['le' => CarbonImmutable::now()->toIso8601String(), 'evenement' => $evenement, 'detail' => $detail, 'ip' => $ip];
        $s->journal = $journal;
        if ($sauver) {
            $s->save();
        }
    }

    public static function masquer(string $email): string
    {
        [$nom, $domaine] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($nom, 0, 2).str_repeat('•', max(1, mb_strlen($nom) - 2)).'@'.$domaine;
    }
}
