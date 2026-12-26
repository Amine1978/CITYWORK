{{--
    Mise en page du contrat (domiciliation ou location d'espace de travail) et de ses avenants. Le titre et les
    articles viennent du modèle modifiable (Paramètres → Modèles de documents), rendus par
    App\Support\Actes ; en-tête, parties et signatures restent fixes ici.
    HTML simple et bien formé (h1, h2, p, ul, strong, em, table), repris dans le fichier Word.
--}}
@include('documents.actes.styles')
@php
    $acte = \App\Support\Actes::completer($acte); // instantanés antérieurs aux modèles
    $c = $acte['centre'];
    $cl = $acte['client'];
@endphp
<article class="acte" aria-label="{{ $acte['title'] }}">
    @include('documents.actes.en-tete')

    <h1>{{ $acte['title'] }}</h1>
    @if (isset($acte['avenant']))
        <p class="acte-subtitle">Contrat du {{ $acte['du'] }} (formule « {{ $acte['formule'] }} ») · prise d’effet le {{ $acte['avenant']['date_effet'] }}</p>
    @else
        <p class="acte-subtitle">Formule « {{ $acte['formule'] }} » · du {{ $acte['du'] }} au {{ $acte['au'] }}</p>
    @endif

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
            {{-- $signatures (facultatif) : ['centre' => [...], 'client' => [...]] avec image (data URI), nom, qualite, le. --}}
            <td>
                <p><strong>Pour le Centre</strong></p>
                <p>{{ $c['nom'] }}{{ $c['representant'] ? ', '.$c['representant'] : '' }}</p>
                @if ($sc = $signatures['centre'] ?? null)
                    @if ($sc['image'])<img class="acte-signature" src="{{ $sc['image'] }}" alt="Signature du représentant du Centre">@endif
                    <p class="acte-muted">Signé électroniquement le {{ $sc['le'] }}</p>
                @else
                    <p class="acte-muted">Signature et cachet</p>
                @endif
            </td>
            <td>
                <p><strong>Pour le Client</strong></p>
                <p>{{ $cl['raison_sociale'] }}{{ $cl['contact'] ? ', '.$cl['contact'] : '' }}</p>
                @if ($sl = $signatures['client'] ?? null)
                    <p class="acte-muted">Lu et approuvé — {{ $sl['nom'] }}{{ $sl['qualite'] ? ', '.$sl['qualite'] : '' }}</p>
                    <img class="acte-signature" src="{{ $sl['image'] }}" alt="Signature du Client">
                    <p class="acte-muted">Signé électroniquement le {{ $sl['le'] }}</p>
                @else
                    <p class="acte-muted">« Lu et approuvé », signature et cachet</p>
                @endif
            </td>
        </tr>
    </table>

    @isset($preuve)
        @include('documents.actes.certificat', ['preuve' => $preuve])
    @endisset
</article>
