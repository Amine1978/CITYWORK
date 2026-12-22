{{--
    Modèle de l'attestation de domiciliation. Texte modifiable ; à faire valider par un juriste.
    $acte vient de App\Support\Actes. HTML simple et bien formé (repris dans le fichier Word).
--}}
@include('documents.actes.styles')
@php
    $c = $acte['centre'];
    $cl = $acte['client'];
@endphp
<article class="acte acte--attestation" aria-label="{{ $acte['title'] }}">
    @include('documents.actes.en-tete')

    <h1>{{ $acte['title'] }}</h1>

    <p>Je soussigné(e){{ $c['representant'] ? ', '.$c['representant'].',' : '' }} agissant en qualité de représentant légal de <strong>{{ $c['nom'] }}</strong>@if ($c['matricule_fiscal']), matricule fiscal {{ $c['matricule_fiscal'] }}@endif, dont le siège est situé {{ $c['adresse'] }},</p>

    <p>atteste que la société <strong>{{ $cl['raison_sociale'] }}</strong>@if ($cl['identifiant_fiscal']), MF / CIN {{ $cl['identifiant_fiscal'] }}@endif, {{ $acte['termine'] ? 'a été domiciliée' : 'est domiciliée' }} à l’adresse ci-dessus, en vertu d’un {{ $acte['domiciliation'] ? 'contrat de domiciliation' : 'contrat de location d’espace de travail' }} (formule « {{ $acte['formule'] }} ») conclu pour la période du <strong>{{ $acte['du'] }}</strong> au <strong>{{ $acte['au'] }}</strong>.</p>

    <p>La présente attestation est délivrée à l’intéressée, à sa demande, pour servir et valoir ce que de droit.</p>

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
