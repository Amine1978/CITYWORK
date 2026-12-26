<?php

namespace App\Livewire\Portal;

use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Visiteur;
use App\Services\Visiteurs;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail client : annoncer ses visiteurs, suivre les visites attendues et passées.
 */
#[Title('Mes visiteurs')]
class PortalVisiteurs extends Component
{
    use Toasts;

    public string $nom = '';

    public string $societe = '';

    public string $telephone = '';

    public string $motif = '';

    public string $date = '';

    public string $heure = '10:00';

    public function mount(): void
    {
        $this->authorize('viewAny', Visiteur::class);
        $this->date = CarbonImmutable::today()->toDateString();
    }

    public function annoncer(Visiteurs $visiteurs): void
    {
        $this->authorize('annoncer', Visiteur::class);
        $data = $this->validate([
            'nom' => ['required', 'string', 'max:120'],
            'societe' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'motif' => ['nullable', 'string', 'max:200'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:'.CarbonImmutable::today()->addMonths(3)->toDateString()],
            'heure' => ['required', 'date_format:H:i'],
        ], [], [
            'nom' => __('visiteurs.fields.nom'), 'societe' => __('visiteurs.fields.societe'), 'telephone' => __('visiteurs.fields.telephone'),
            'motif' => __('visiteurs.fields.motif'), 'date' => __('visiteurs.fields.attendu_le'), 'heure' => __('visiteurs.fields.heure'),
        ]);

        $cle = 'portail-visiteur:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 30)) {
            $this->addError('nom', __('auth.throttle', ['seconds' => RateLimiter::availableIn($cle), 'minutes' => (int) ceil(RateLimiter::availableIn($cle) / 60)]));

            return;
        }
        RateLimiter::hit($cle, 3600);

        $attendu = CarbonImmutable::parse($data['date'].' '.$data['heure']);
        try {
            $v = $visiteurs->annoncer(Client::query()->findOrFail((int) auth()->user()?->client_id), $data, $attendu);
        } catch (DomainException $e) {
            $this->addError('heure', $e->getMessage());

            return;
        }
        $this->reset('nom', 'societe', 'telephone', 'motif');
        $this->toast('success', __('visiteurs.portal.annonce'), __('visiteurs.portal.annonce_text', ['nom' => $v->nom, 'date' => $attendu->format('d/m/Y à H:i')]));
    }

    public function annuler(int $id, Visiteurs $visiteurs): void
    {
        // Portée du portail : seul un visiteur du client est trouvé.
        $v = Visiteur::query()->findOrFail($id);
        $this->authorize('annuler', $v);
        try {
            $visiteurs->annuler($v);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->toast('success', __('visiteurs.toasts.annule'));
    }

    public function render(): View
    {
        return view('livewire.portal.portal-visiteurs', [
            'aVenir' => Visiteur::query()->whereIn('statut', ['annonce', 'present'])->orderByRaw('COALESCE(arrive_le, attendu_le)')->limit(50)->get(),
            'passes' => Visiteur::query()->whereIn('statut', ['parti', 'absent'])
                ->where(fn ($q) => $q->where('arrive_le', '>=', CarbonImmutable::today()->subMonths(3))
                    ->orWhere(fn ($w) => $w->whereNull('arrive_le')->where('attendu_le', '>=', CarbonImmutable::today()->subMonths(3))))
                ->orderByRaw('COALESCE(arrive_le, attendu_le) DESC')->limit(50)->get(),
            'conservation' => (int) config('citywork.visiteurs.conservation_mois', 12),
        ])->layout('components.layouts.portal');
    }
}
