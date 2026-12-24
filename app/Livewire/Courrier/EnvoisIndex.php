<?php

namespace App\Livewire\Courrier;

use App\Jobs\EnvoyerAvisMobile;
use App\Livewire\Concerns\Toasts;
use App\Models\Courrier;
use App\Models\EnvoiNotification;
use App\Services\AvisCourrier;
use App\Services\Mobile\Messager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Journal des avis envoyés (e-mail, SMS, WhatsApp) avec le résultat et le renvoi.
 */
#[Title('Journal des envois')]
class EnvoisIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $canal = '';

    #[Url(except: '')]
    public string $statut = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Courrier::class);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'canal', 'statut'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, EnvoiNotification>
     */
    #[Computed]
    public function envois(): LengthAwarePaginator
    {
        return EnvoiNotification::query()->with('client:id,raison_sociale')
            ->when(in_array($this->canal, ['email', 'sms', 'whatsapp'], true), fn (Builder $q) => $q->where('canal', $this->canal))
            ->when(in_array($this->statut, ['envoye', 'simule', 'echec'], true), fn (Builder $q) => $q->where('statut', $this->statut))
            ->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('client', fn ($c) => $c->search($this->search))
                ->orWhere('destinataire', 'like', '%'.$this->search.'%')))
            ->latest('id')->paginate(25);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function compteurs(): array
    {
        return EnvoiNotification::query()->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut')->map(fn ($n) => (int) $n)->all();
    }

    public function renvoyer(int $id, AvisCourrier $avis): void
    {
        $this->authorize('create', Courrier::class);
        $envoi = EnvoiNotification::query()->findOrFail($id);
        if ($envoi->canal === 'email') {
            $courrier = $envoi->courrier_id ? Courrier::query()->find($envoi->courrier_id) : null;
            abort_if($courrier === null, 404);
            $avis->notifier($courrier, $courrier->estNumerise() ? AvisCourrier::SCAN : AvisCourrier::RECU);
        } else {
            EnvoyerAvisMobile::dispatch($envoi->client_id, $envoi->courrier_id, $envoi->canal, $envoi->destinataire, $envoi->message);
        }
        unset($this->envois, $this->compteurs);
        $this->toast('success', __('courrier.envois.resent'));
    }

    public function render(Messager $messager): View
    {
        return view('livewire.courrier.envois-index', [
            'canManage' => auth()->user()->can('create', Courrier::class),
            'fournisseurs' => [
                'sms' => [$messager->fournisseur(Messager::SMS), $messager->pret(Messager::SMS)],
                'whatsapp' => [$messager->fournisseur(Messager::WHATSAPP), $messager->pret(Messager::WHATSAPP)],
            ],
        ]);
    }
}
