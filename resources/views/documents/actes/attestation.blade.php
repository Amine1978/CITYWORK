{{--
    Mise en page de l'attestation de domiciliation. Le titre et le texte viennent du modèle
    modifiable (Paramètres → Modèles de documents), rendus par App\Support\Actes.
    HTML simple et bien formé (repris dans le fichier Word).
--}}
@include('documents.actes.styles')
@php
    $acte = \App\Support\Actes::completer($acte);
    $c = $acte['centre'];
    $cl = $acte['client'];
@endphp
<article class="acte acte--attestation" aria-label="{{ $acte['title'] }}">
    @include('documents.actes.en-tete')

    <h1>{{ $acte['title'] }}</h1>

    {!! $acte['corps'] !!}

    <p class="acte-fait">Fait à {{ $acte['ville'] }}, le {{ $acte['fait_le'] }}.</p>

    <table class="acte-cachet">
        <tr>
            <td>
                <p><strong>{{ $c['nom'] }}</strong></p>
                @if ($c['representant'])<p>{{ $c['representant'] }}</p>@endif
                <p class="acte-muted">Cachet et signature</p>
            </td>
        </tr>
    </table>
</article>
