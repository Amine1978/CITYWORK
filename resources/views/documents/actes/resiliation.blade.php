{{--
    Mise en page du contrat de résiliation. Le titre et les articles viennent du modèle
    modifiable (Paramètres → Modèles de documents), rendus par App\Support\Actes ; en-tête,
    parties et signatures restent fixes ici. HTML simple et bien formé (repris dans le Word).
--}}
@include('documents.actes.styles')
@php
    $acte = \App\Support\Actes::completer($acte);
    $c = $acte['centre'];
    $cl = $acte['client'];
    $r = $acte['resiliation'] ?? null;
@endphp
<article class="acte acte--resiliation" aria-label="{{ $acte['title'] }}">
    @include('documents.actes.en-tete')

    <h1>{{ $acte['title'] }}</h1>
    <p class="acte-subtitle">Formule « {{ $acte['formule'] }} » · contrat du {{ $acte['du'] }} au {{ $acte['au'] }}{{ $r ? ' · résilié au '.$r['date_sortie'] : '' }}</p>

    <p class="acte-entre">Entre les soussignés :</p>
    <table class="acte-parties">
        <tr>
            <td>
                <p><strong>{{ $c['nom'] }}</strong></p>
                @if ($c['matricule_fiscal'])<p>Matricule fiscal : {{ $c['matricule_fiscal'] }}</p>@endif
                <p>{{ $c['adresse'] }}</p>
                @if ($c['representant'])<p>Représenté par {{ $c['representant'] }}</p>@endif
                <p><em>ci-après « le Centre »</em></p>
            </td>
            <td>
                <p><strong>{{ $cl['raison_sociale'] }}</strong></p>
                @if ($cl['identifiant_fiscal'])<p>MF / CIN : {{ $cl['identifiant_fiscal'] }}</p>@endif
                @if ($cl['adresse'])<p>{{ $cl['adresse'] }}</p>@endif
                @if ($cl['contact'])<p>Représenté par {{ $cl['contact'] }}</p>@endif
                <p><em>ci-après « le Client »</em></p>
            </td>
        </tr>
    </table>
    <p class="acte-entre">Il a été convenu ce qui suit :</p>

    @foreach ($acte['articles'] as $article)
        <h2>Article {{ $loop->iteration }} – {{ $article['titre'] }}</h2>
        {!! $article['html'] !!}
    @endforeach

    <p class="acte-fait">Fait à {{ $acte['ville'] }}, le {{ $acte['fait_le'] }}, en deux exemplaires originaux.</p>

    <table class="acte-sign">
        <tr>
            <td>
                <p><strong>Pour le Centre</strong></p>
                <p>{{ $c['nom'] }}{{ $c['representant'] ? ', '.$c['representant'] : '' }}</p>
                <p class="acte-muted">Signature et cachet</p>
            </td>
            <td>
                <p><strong>Pour le Client</strong></p>
                <p>{{ $cl['raison_sociale'] }}{{ $cl['contact'] ? ', '.$cl['contact'] : '' }}</p>
                <p class="acte-muted">« Lu et approuvé », signature et cachet</p>
            </td>
        </tr>
    </table>
</article>
