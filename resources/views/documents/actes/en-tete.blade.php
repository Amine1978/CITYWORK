<table class="acte-head" role="presentation">
    <tr>
        <td>
            @php $logoActe = app(\App\Services\Marque::class)->dataUri(); @endphp
            @if ($logoActe)
                <img src="{{ $logoActe }}" alt="{{ $acte['centre']['nom'] }}" class="acte-logo">
            @endif
            <p class="acte-brand">{{ $acte['centre']['nom'] }}</p>
            <p class="acte-muted">{{ $acte['centre']['adresse'] }}</p>
            @if ($acte['centre']['telephone'] || $acte['centre']['email'])
                <p class="acte-muted">{{ collect([$acte['centre']['telephone'], $acte['centre']['email']])->filter()->join(' · ') }}</p>
            @endif
            @if ($acte['centre']['matricule_fiscal'])
                <p class="acte-muted">{{ __('factures.doc.mf', ['mf' => $acte['centre']['matricule_fiscal']]) }}</p>
            @endif
        </td>
        <td class="acte-ref">{{ $acte['reference'] }}</td>
    </tr>
</table>
