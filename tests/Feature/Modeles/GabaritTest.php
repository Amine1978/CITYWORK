<?php

use App\Support\DiffTexte;
use App\Support\Gabarit;

$valeurs = ['client' => 'Atlas & Fils <SARL>', 'bureau' => 'Bureau 3', 'majoration' => null, 'horaires' => '', 'prix_ht' => '90,000 TND'];
$champs = ['client', 'bureau', 'majoration', 'horaires', 'prix_ht'];

it('échappe le texte et les valeurs, remplace les champs et met en forme', function () use ($valeurs) {
    $html = Gabarit::html("Pour **{client}** : *{prix_ht}* <script>alert(1)</script>\nsuite\n\n- un\n- deux {bureau}", $valeurs);

    expect($html)->toBe("<p>Pour <strong>Atlas &amp; Fils &lt;SARL&gt;</strong> : <em>90,000 TND</em> &lt;script&gt;alert(1)&lt;/script&gt;<br>suite</p>\n<ul><li>un</li><li>deux Bureau 3</li></ul>");
});

it('résout les conditions, avec sinon et imbrication, et retire les paragraphes vides', function () use ($valeurs) {
    expect(Gabarit::html('[si bureau]Le bureau {bureau}[si majoration], majoré de {majoration}[/si].[sinon]Aucun bureau.[/si]', $valeurs))->toBe('<p>Le bureau Bureau 3.</p>')
        ->and(Gabarit::html('[si majoration]Majoré.[sinon]Prix fixe.[/si]', $valeurs))->toBe('<p>Prix fixe.</p>')
        ->and(Gabarit::html("Début.\n\n[si horaires]Ouvert {horaires}.[/si]\n\nFin.", $valeurs))->toBe("<p>Début.</p>\n<p>Fin.</p>")
        ->and(Gabarit::texte('Contrat **{client}** [si bureau]({bureau})[/si]', $valeurs))->toBe('Contrat Atlas & Fils <SARL> (Bureau 3)');
});

it('signale les erreurs de saisie', function () use ($champs) {
    $erreurs = fn (string $t) => Gabarit::erreurs($t, $champs);

    expect($erreurs('Texte {client} [si bureau]ok[/si] **gras** *it*'))->toBe([])
        ->and($erreurs('{inconnu}'))->toBe(['Champ inconnu : {inconnu}.'])
        ->and($erreurs('[si autre]x[/si]'))->toBe(['Condition sur un champ inconnu : autre.'])
        ->and($erreurs('[si bureau]x'))->toBe(['Une condition n’est pas fermée par [/si].'])
        ->and($erreurs('x[/si]'))->toBe(['[/si] sans [si …] correspondant.'])
        ->and($erreurs('[sinon]'))->toBe(['[sinon] hors d’une condition, ou en double.'])
        ->and($erreurs('[si bureau]a[sinon]b[sinon]c[/si]'))->toBe(['[sinon] hors d’une condition, ou en double.'])
        ->and($erreurs('**gras'))->toBe(['Gras non refermé : il manque un « ** ».'])
        ->and($erreurs('*italique'))->toBe(['Italique non refermé : il manque un « * ».'])
        ->and($erreurs('prix {prix_ht'))->toBe(['Accolade isolée : un champ s’écrit {nom_du_champ}.'])
        ->and($erreurs('[si]x[/si]'))->toContain('Balise mal écrite : [si] (attendu [si champ], [sinon] ou [/si]).');
});

it('compare deux textes ligne à ligne puis mot à mot', function () {
    $html = DiffTexte::html("Titre\nUn préavis d’un mois.\nFin", "Titre\nUn préavis de deux mois.\nAjout <b>\nFin");

    expect($html)->toBe('<p>Titre</p><p>Un préavis <del>d’un </del><ins>de deux </ins>mois.</p><p><ins>Ajout &lt;b&gt;</ins></p><p>Fin</p>')
        ->and(DiffTexte::identiques("a\r\nb\n", 'a'."\n".'b'))->toBeTrue()
        ->and(DiffTexte::html("1\n2\n3\n4\nx\n5\n6\n7", "1\n2\n3\n4\ny\n5\n6\n7", 1))
        ->toBe('<p class="diff-ellipse" aria-hidden="true">…</p><p>4</p><p><del>x</del><ins>y</ins></p><p>5</p><p class="diff-ellipse" aria-hidden="true">…</p>');
});
