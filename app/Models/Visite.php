<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Visite des locaux par un prospect : planifiée (confirmation et rappel la veille par
 * e-mail), puis faite (compte rendu), manquée (absent) ou annulée.
 *
 * @property int $id
 * @property int $prospect_id
 * @property CarbonImmutable $debut
 * @property int $duree_minutes
 * @property int|null $conseiller_id
 * @property string $statut prevue | faite | absent | annulee
 * @property string|null $compte_rendu
 * @property CarbonImmutable|null $confirmation_envoyee_le
 * @property CarbonImmutable|null $rappel_envoye_le
 */
class Visite extends Model
{
    public const STATUTS = ['prevue', 'faite', 'absent', 'annulee'];

    protected $fillable = ['prospect_id', 'debut', 'duree_minutes', 'conseiller_id', 'statut', 'compte_rendu', 'confirmation_envoyee_le', 'rappel_envoye_le', 'cree_par'];

    protected $attributes = ['statut' => 'prevue', 'duree_minutes' => 30];

    protected function casts(): array
    {
        return [
            'debut' => 'immutable_datetime',
            'duree_minutes' => 'integer',
            'confirmation_envoyee_le' => 'immutable_datetime',
            'rappel_envoye_le' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Prospect, $this>
     */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function conseiller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conseiller_id');
    }

    public function fin(): CarbonImmutable
    {
        return $this->debut->addMinutes($this->duree_minutes);
    }

    public function statutColor(): string
    {
        return match ($this->statut) {
            'faite' => 'success',
            'absent' => 'danger',
            'annulee' => 'neutral',
            default => 'info',
        };
    }

    /**
     * Invitation au format iCalendar (pièce jointe des e-mails).
     */
    public function ics(string $lieu, string $organisateur, string $methode = 'REQUEST'): string
    {
        $fmt = fn (CarbonImmutable $d) => $d->utc()->format('Ymd\THis\Z');
        $echapper = fn (string $t) => addcslashes(str_replace(["\r\n", "\n"], '\n', $t), ',;\\');

        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//CITYWORK//Visites//FR', 'METHOD:'.$methode,
            'BEGIN:VEVENT',
            'UID:visite-'.$this->id.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'citywork'),
            'DTSTAMP:'.$fmt(CarbonImmutable::now()),
            'DTSTART:'.$fmt($this->debut),
            'DTEND:'.$fmt($this->fin()),
            'SUMMARY:'.$echapper(__('prospects.visites.ics_titre', ['centre' => $organisateur])),
            'LOCATION:'.$echapper($lieu),
            'STATUS:'.($methode === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED'),
            'SEQUENCE:'.$this->updated_at->timestamp, // change à chaque modification : l'agenda remplace l'invitation
            'END:VEVENT', 'END:VCALENDAR', '',
        ]);
    }
}
