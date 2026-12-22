{{--
    Certificat de signature électronique, joint au contrat signé (dernière page du PDF).
    $preuve : reference, titre, document_hash, signataire, qualite, email, signee_le, ip, user_agent,
    mode, centre, representant, journal (le, evenement, detail).
--}}
<section class="acte-certificat" aria-label="Certificat de signature électronique">
    <h1>Certificat de signature électronique</h1>
    <p class="acte-subtitle">{{ $preuve['titre'] }} · {{ $preuve['reference'] }}</p>

    <h2>Document signé</h2>
    <table>
        <tr><th>Titre</th><td>{{ $preuve['titre'] }}</td></tr>
        <tr><th>Référence</th><td>{{ $preuve['reference'] }}</td></tr>
        <tr><th>Empreinte du texte présenté (SHA-256)</th><td class="acte-hash">{{ $preuve['document_hash'] }}</td></tr>
    </table>

    <h2>Signataire pour le Client</h2>
    <table>
        <tr><th>Nom et qualité</th><td>{{ $preuve['signataire'] }}{{ $preuve['qualite'] ? ', '.$preuve['qualite'] : '' }}</td></tr>
        <tr><th>Adresse e-mail vérifiée</th><td>{{ $preuve['email'] }} (code à usage unique)</td></tr>
        <tr><th>Date et heure</th><td>{{ $preuve['signee_le'] }} (heure de Tunis)</td></tr>
        <tr><th>Mode de signature</th><td>{{ $preuve['mode'] }}</td></tr>
        <tr><th>Adresse IP</th><td>{{ $preuve['ip'] }}</td></tr>
        <tr><th>Navigateur</th><td>{{ $preuve['user_agent'] }}</td></tr>
    </table>

    <h2>Signataire pour le Centre</h2>
    <table>
        <tr><th>Centre</th><td>{{ $preuve['centre'] }}</td></tr>
        <tr><th>Représentant</th><td>{{ $preuve['representant'] ?: '—' }} (signature enregistrée, apposée à la signature du Client)</td></tr>
    </table>

    <h2>Journal de la signature</h2>
    <table>
        @foreach ($preuve['journal'] as $e)
            <tr><th>{{ $e['le'] }}</th><td>{{ $e['evenement'] }}@if (! empty($e['detail'])) — {{ $e['detail'] }}@endif</td></tr>
        @endforeach
    </table>

    <p class="acte-muted">Signature électronique simple : le signataire a reçu le contrat par un lien personnel, confirmé son adresse e-mail par un code à usage unique, déclaré avoir lu et accepté le contrat, puis apposé sa signature. L’empreinte SHA-256 permet de vérifier que le texte signé n’a pas été modifié. Cette procédure et sa valeur probante doivent être validées par un juriste.</p>
</section>
