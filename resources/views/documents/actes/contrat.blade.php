{{--
    Modèle du contrat (domiciliation ou location d'espace de travail).
    Les clauses ci-dessous sont un modèle : elles doivent être relues et validées par un juriste
    avant usage. Le texte peut être modifié librement ; $acte vient de App\Support\Actes.
    Contraintes : HTML simple et bien formé (h1, h2, p, strong, em, table), repris tel quel
    dans le fichier Word.
--}}
@include('documents.actes.styles')
@php
    $c = $acte['centre'];
    $cl = $acte['client'];
@endphp
<article class="acte" aria-label="{{ $acte['title'] }}">
    @include('documents.actes.en-tete')

    <h1>{{ $acte['title'] }}</h1>
    <p class="acte-subtitle">Formule « {{ $acte['formule'] }} » · du {{ $acte['du'] }} au {{ $acte['au'] }}</p>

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

    <h2>Article 1 – Objet</h2>
    @if ($acte['domiciliation'])
        <p>Le Centre met à la disposition du Client, qui l’accepte, son adresse sise {{ $c['adresse'] }}, afin que le Client y établisse son siège social. Le service comprend la réception et la conservation du courrier adressé au Client, ainsi que sa mise à disposition à l’accueil du Centre.</p>
    @elseif ($acte['bureau'])
        <p>Le Centre met à la disposition du Client, qui l’accepte, le bureau « {{ $acte['bureau'] }} », situé dans ses locaux sis {{ $c['adresse'] }}, selon la formule « {{ $acte['formule'] }} ». Le bureau est attribué au Client pour toute la durée du contrat.</p>
    @else
        <p>Le Centre met à la disposition du Client, qui l’accepte, un espace de travail dans ses locaux sis {{ $c['adresse'] }}, selon la formule « {{ $acte['formule'] }} ». Aucun bureau n’est attribué de façon permanente.</p>
    @endif

    <h2>Article 2 – Durée</h2>
    <p>Le présent contrat est conclu pour une durée de {{ $acte['duree_mois'] }} mois, du {{ $acte['du'] }} au {{ $acte['au'] }} inclus. Il peut être renouvelé par la signature d’un nouveau contrat portant sur la période suivante.</p>

    <h2>Article 3 – Prix et majoration</h2>
    <p>En contrepartie des prestations, le Client verse au Centre une redevance mensuelle de {{ $acte['prix_ht'] }} hors taxes, majorée de la TVA au taux de {{ $acte['taux_tva'] }}, soit {{ $acte['prix_ttc'] }} toutes taxes comprises. Le droit de timbre en vigueur ({{ $acte['timbre'] }}) s’ajoute à chaque facture.</p>
    @if ($acte['majoration'])
        <p>En cas de renouvellement, la redevance est majorée de {{ $acte['majoration'] }} par an. Cette majoration est cumulative d’une année sur l’autre et ne s’applique pas aux factures déjà émises.</p>
    @else
        <p>En cas de renouvellement, la redevance applicable est celle prévue au nouveau contrat.</p>
    @endif

    <h2>Article 4 – Paiement</h2>
    <p>La redevance est facturée chaque mois. Chaque facture est payable dans un délai de {{ $acte['echeance_jours'] }} jours à compter de sa date d’émission, en espèces, par chèque, par virement bancaire, par carte bancaire ou par traite. Tout retard de paiement donne lieu à des relances et peut entraîner la suspension des services après un dernier avis resté sans effet.</p>

    <h2>Article 5 – Obligations du Centre</h2>
    @if ($acte['domiciliation'])
        <p>Le Centre s’engage à permettre au Client d’utiliser son adresse comme siège social pendant toute la durée du contrat, à réceptionner et conserver son courrier avec diligence, à l’informer des envois reçus et à garder confidentielles les informations dont il a connaissance.</p>
    @else
        <p>Le Centre s’engage à assurer au Client l’accès paisible à l’espace mis à disposition{{ $acte['horaires'] ? ' aux horaires d’ouverture ('.$acte['horaires'].')' : ' aux horaires d’ouverture' }}, à maintenir les locaux en bon état de propreté et de fonctionnement, et à fournir les services communs prévus par la formule (accueil, connexion Internet, espaces partagés).</p>
    @endif

    <h2>Article 6 – Obligations du Client</h2>
    @if ($acte['domiciliation'])
        <p>Le Client s’engage à payer la redevance aux échéances convenues, à informer le Centre de toute modification de sa situation juridique (dénomination, représentant légal, activité), à retirer régulièrement son courrier et, à la fin du contrat, à transférer son siège social et à en justifier auprès du Centre.</p>
    @else
        <p>Le Client s’engage à payer la redevance aux échéances convenues, à utiliser l’espace conformément à sa destination et au règlement intérieur du Centre, à ne pas céder ni sous-louer tout ou partie des droits qu’il tient du présent contrat, et à restituer l’espace en bon état à la fin du contrat.</p>
    @endif

    <h2>Article 7 – Résiliation</h2>
    <p>Chacune des parties peut résilier le présent contrat par écrit, moyennant un préavis de {{ $acte['preavis_mois'] }} mois. En cas de manquement grave de l’une des parties, notamment le défaut de paiement, le contrat peut être résilié de plein droit huit jours après une mise en demeure restée sans effet.</p>

    <h2>Article 8 – Litiges</h2>
    <p>Le présent contrat est soumis au droit tunisien. Les parties s’efforceront de régler à l’amiable tout différend relatif à son interprétation ou à son exécution ; à défaut, le litige sera porté devant les tribunaux de {{ $acte['ville'] }}, seuls compétents.</p>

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
