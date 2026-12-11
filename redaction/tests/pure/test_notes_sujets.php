<?php
// Pure PHP check of the grades of the assigned subjects mode (no Moodle needed).
// Usage: php test_notes_sujets.php

define('MOODLE_INTERNAL', true);
require(__DIR__ . '/../../classes/notes_sujets.php');

use mod_redaction\notes_sujets;

$failures = 0;
function test(string $label, callable $fn): void {
    global $failures;
    $ok = false;
    try {
        $ok = (bool) $fn();
    } catch (\Throwable $e) {
        echo 'EXC   ' . $e->getMessage() . "\n";
    }
    echo ($ok ? 'PASS' : 'FAIL') . '  ' . $label . "\n";
    if (!$ok) {
        $failures++;
    }
}

/** True when reading the raw answer throws. */
function refuse(string $brut): bool {
    try {
        notes_sujets::lire_reponse_ia($brut);
    } catch (\UnexpectedValueException $e) {
        return true;
    }
    return false;
}

// Feedback window (17/11/2026): how many expected elements the answer key holds, never which ones.
test('éléments attendus : repères distincts du corrigé', fn() => notes_sujets::nb_attendus("E1 : la semelle. E2 : la hauteur. Voir E1.") === 2);
test('éléments attendus : minuscules et espace acceptés', fn() => notes_sujets::nb_attendus('e1 : a ; E 2 : b ; E3 : c') === 3);
test('éléments attendus : un corrigé sans repère en a 0', fn() => notes_sujets::nb_attendus('La poutre plie.') === 0);
test('éléments attendus : un mot comme « E10x » ou « FE1 » ne compte pas', fn() => notes_sujets::nb_attendus('FE1 et E10x') === 0);

test('moyenne', fn() => notes_sujets::note_soumission([14.0, 18.0]) === 16.0);
test('moyenne arrondie au dixième (ce que l\'élève voit compte)', fn() => notes_sujets::note_soumission([10.0, 10.0, 11.0]) === 10.3);
test('une note manque : pas de note', fn() => notes_sujets::note_soumission([14.0, null]) === null);
test('aucune note : pas de note', fn() => notes_sujets::note_soumission([]) === null);

test('la meilleure ne baisse pas', fn() => notes_sujets::meilleure([12, 17, 9], null) === 17.0);
test('la meilleure lit les valeurs de la base', fn() => notes_sujets::meilleure(['12.00000', '9.50000'], null) === 12.0);
test('la meilleure ignore une note absente', fn() => notes_sujets::meilleure([null, 11.0], null) === 11.0);
test('aucune évaluation : pas de note', fn() => notes_sujets::meilleure([], null) === null);
test('le professeur prime, même plus bas', fn() => notes_sujets::meilleure([17], 10.0) === 10.0);
test('le professeur prime, même plus haut', fn() => notes_sujets::meilleure([17], 19.0) === 19.0);
test('le professeur note sans évaluation', fn() => notes_sujets::meilleure([], 12.0) === 12.0);
test('un zéro du professeur reste une note', fn() => notes_sujets::meilleure([17], 0.0) === 0.0);

test('membres au moment de la soumission', function () {
    // A et B sur l'éval 1 (15) ; C entre, éval 2 (17) avec A et C.
    $notes = notes_sujets::pour_membres([1 => 15.0, 2 => 17.0], [1 => [101, 102], 2 => [101, 103]], []);
    ksort($notes);
    return $notes === [101 => 17.0, 102 => 15.0, 103 => 17.0];
});
test('une note plus basse ne fait pas baisser un membre', function () {
    $notes = notes_sujets::pour_membres([1 => '17.00000', 2 => '9.00000'], [1 => [101], 2 => [101]], []);
    return $notes === [101 => 17.0];
});
test('le professeur prime pour chaque membre désigné', function () {
    $notes = notes_sujets::pour_membres([1 => 17.0], [1 => [101, 102]], [101 => 10.0, 102 => 10.0, 103 => 10.0]);
    ksort($notes);
    return $notes === [101 => 10.0, 102 => 10.0, 103 => 10.0];
});
test('une évaluation sans membre ne crédite personne', fn() => notes_sujets::pour_membres([1 => 15.0], [], []) === []);

test('réponse IA : JSON simple', function () {
    $lu = notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 15.5, "commentaire": "Bien vu."}');
    return $lu['note'] === 15.5 && $lu['commentaire'] === 'Bien vu.';
});
test('réponse IA : note entière rendue en décimal', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 20, "commentaire": "Oui."}')['note'] === 20.0);
test('réponse IA : JSON entre clôtures accepté', function () {
    $lu = notes_sujets::lire_reponse_ia("Voici :\n```json\n{\"attendus\": [\"E1\", \"E2\"], \"note\": 0, \"commentaire\": \"Hors sujet.\"}\n```\n");
    return $lu['note'] === 0.0 && $lu['commentaire'] === 'Hors sujet.';
});
test('réponse IA : texte quelconque refusé', fn() => refuse('Très bon travail, 15/20'));
test('réponse IA : vide refusée', fn() => refuse(''));
test('réponse IA : note absente refusée', fn() => refuse('{"commentaire": "Oui."}'));
test('réponse IA : commentaire absent refusé', fn() => refuse('{"attendus": ["E1", "E2"], "note": 12}'));
test('réponse IA : commentaire vide refusé', fn() => refuse('{"attendus": ["E1", "E2"], "note": 12, "commentaire": "  "}'));
test('réponse IA : note non numérique refusée', fn() => refuse('{"attendus": ["E1", "E2"], "note": "bien", "commentaire": "Oui."}'));
test('réponse IA : note booléenne refusée', fn() => refuse('{"attendus": ["E1", "E2"], "note": true, "commentaire": "Oui."}'));
test('réponse IA : 25 refusé', fn() => refuse('{"attendus": ["E1", "E2"], "note": 25, "commentaire": "Oui."}'));
test('réponse IA : note négative refusée', fn() => refuse('{"attendus": ["E1", "E2"], "note": -1, "commentaire": "Oui."}'));
test('réponse IA : liste JSON refusée', fn() => refuse('[1, 2]'));

const HTML = 1;
const BRUT = notes_sujets::FORMAT_TEXTE;
test('texte HTML : balises retirées', fn() =>
    notes_sujets::texte_reponse('<p>Le rotor <strong>arrière</strong></p><p>tourne &amp; pivote</p>', HTML) === "Le rotor arrière\ntourne & pivote");
test('texte HTML : paragraphe vide', fn() => notes_sujets::texte_reponse('<p>&nbsp;</p><p><br></p> ', HTML) === '');
test('texte HTML : un signe inférieur échappé reste', fn() =>
    notes_sujets::texte_reponse('<p>rayon &lt;5 cm donc serré</p>', HTML) === 'rayon <5 cm donc serré');
test('texte brut : un signe inférieur ne coupe rien', fn() =>
    notes_sujets::texte_reponse('rayon <5 cm donc serré', BRUT) === 'rayon <5 cm donc serré');
test('texte brut : rien n\'est décodé ni retiré', fn() =>
    notes_sujets::texte_reponse('  a &lt; b <b>gras</b> ', BRUT) === 'a &lt; b <b>gras</b>');
test('texte brut : blancs seulement, vide', fn() => notes_sujets::texte_reponse(" \n\u{00A0} ", BRUT) === '');
test('texte : null accepté', fn() => notes_sujets::texte_reponse(null, BRUT) === '' && notes_sujets::texte_reponse(null, HTML) === '');

// Le commentaire de l'IA et la phrase écrite par le plugin.
const PHRASES = [
    'fonctionnement' => 'PHRASE-FONCTIONNEMENT', 'les_deux' => 'PHRASE-LES-DEUX',
    'precision' => 'PHRASE-PRECISION', 'juste' => 'PHRASE-JUSTE',
];
/** Comment shown to the student, from the fields of the AI answer. */
function final_ia(float $note, string $commentaire, ?array $attendus, array $erreurs = [], float $seuil = 16.0): string {
    return notes_sujets::commentaire_final(
        ['note' => $note, 'commentaire' => $commentaire, 'attendus' => $attendus, 'erreurs' => $erreurs], $seuil, PHRASES);
}

test('« Si absent : » retiré à la lecture', function() {
    $lu = notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 12, "commentaire": "Tu as raison. Si absent : il manque ceci."}');
    return $lu['commentaire'] === 'Tu as raison. il manque ceci.';
});
test('« si absent: » retiré quelle que soit la casse', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 12, "commentaire": "Oui. si absent: non."}')['commentaire'] === 'Oui. non.');
test('un commentaire réduit à « Si absent : » est refusé', fn() => refuse('{"attendus": ["E1", "E2"], "note": 12, "commentaire": " Si absent : "}'));
test('attendus et erreurs lus', function() {
    $lu = notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2 : le fonctionnement"], "erreurs": ["X1"], "note": 12, "commentaire": "Oui."}');
    return $lu['attendus'] === ['E1', 'E2'] && $lu['erreurs'] === ['X1'];
});
test('attendus vides : liste vide, pas null', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": [], "note": 2, "commentaire": "Non."}')['attendus'] === []);
test('sans attendus : refusé, l\'essai est rendu au groupe', fn() => refuse('{"note": 18, "commentaire": "Oui."}'));
test('attendus qui ne sont pas une liste : refusé', fn() => refuse('{"attendus": "E1 E2", "note": 18, "commentaire": "Oui."}'));
test('sans erreurs : liste vide', fn() => notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 12, "commentaire": "Oui."}')['erreurs'] === []);
test('« n\'a pas cité » et « tu n\'as pas donné » sont retirés', function() {
    $f = final_ia(12.0, 'Bien vu. Elle n\'a pas cité la voie. Tu n\'as pas donné le rôle du rail.', ['E1', 'E2']);
    return strpos($f, 'la voie') === false && strpos($f, 'rôle du rail') === false && strpos($f, 'Bien vu') !== false;
});

test('pièce citée, fonctionnement absent : ne dit jamais que la pièce manque', function() {
    $texte = final_ia(12, 'Tu as cité les rails. Il manque la pièce qui dirige.', ['E1']);
    return $texte === 'Tu as cité les rails. PHRASE-FONCTIONNEMENT';
});
test('pièce citée, même avec « mais il manque la pièce » dans la phrase', fn() =>
    final_ia(12, 'Tu cites les rails, mais il manque la pièce qui dirige.', ['E1']) === 'Tu cites les rails. PHRASE-FONCTIONNEMENT');
test('E2 sans E1 : une phrase qui n\'affirme pas que la pièce manque', fn() =>
    final_ia(12, 'Tu expliques le rôle du rotor de queue.', ['E2']) === 'Tu expliques le rôle du rotor de queue. PHRASE-LES-DEUX');
test('rien de présent : une phrase qui n\'affirme pas que la pièce manque', fn() =>
    final_ia(4, 'Cette idée est fausse. Il manque la pièce.', []) === 'Cette idée est fausse. PHRASE-LES-DEUX');
test('à 16 : rien ne manque', fn() => final_ia(16, 'Bien vu. Il manque juste un détail.', ['E1', 'E2']) === 'Bien vu.');
test('à 20 : rien ne manque', fn() => final_ia(20, 'Bravo, il manque un mot.', ['E1', 'E2']) === 'Bravo.');
test('à 18 : rien ne manque, même si l\'IA a oublié un attendu', fn() => final_ia(18, 'Bien vu.', ['E1']) === 'Bien vu.');
test('seuil réglé : au-dessus, rien ne manque', fn() => final_ia(15, 'Bien vu.', ['E1'], [], 14.0) === 'Bien vu.');
test('tout présent mais une erreur : rien à ajouter', fn() =>
    final_ia(12, 'Cette idée est fausse.', ['E1', 'E2'], ['X1']) === 'Cette idée est fausse.');
test('tout présent, sans erreur, sous le seuil : demander de préciser', fn() =>
    final_ia(14, 'Bien vu.', ['E1', 'E2']) === 'Bien vu. PHRASE-PRECISION');
test('seul « il manque » de l\'IA, à 18 : phrase neutre', fn() => final_ia(18, 'Il manque un mot.', ['E1', 'E2']) === 'PHRASE-JUSTE');
test('seul « il manque » de l\'IA, à 12 : la phrase du plugin seule', fn() =>
    final_ia(12, 'Il manque la pièce.', ['E1']) === 'PHRASE-FONCTIONNEMENT');
test('une phrase sans « manque » reste entière', fn() =>
    final_ia(12, 'Tu dis que le volant dirige, et cette idée est fausse.', ['E1']) === 'Tu dis que le volant dirige, et cette idée est fausse. PHRASE-FONCTIONNEMENT');
test('« mais tu ne dis pas que… » : la suite part avec l\'explication', fn() =>
    final_ia(12, 'Tu cites les chenilles, mais tu ne dis pas comment : c\'est la différence de vitesse qui compte.', ['E1'])
        === 'Tu cites les chenilles. PHRASE-FONCTIONNEMENT');
test('« Mais tu ne dis pas que… » en début de phrase : phrase retirée', fn() =>
    final_ia(12, 'Tu cites l\'articulation. Mais tu ne dis pas que la machine se plie.', ['E1']) === 'Tu cites l\'articulation. PHRASE-FONCTIONNEMENT');
test('« En revanche, il manque… » : pas de « En revanche. » seul', fn() =>
    final_ia(12, 'Tu expliques le rotor de queue. En revanche, il manque le grand rotor.', ['E1']) === 'Tu expliques le rotor de queue. PHRASE-FONCTIONNEMENT');
test('« Par contre, tu ne parles pas… » : pas de « Par contre. » seul', fn() =>
    final_ia(12, 'Tu expliques le rotor de queue. Par contre, tu ne parles pas du grand rotor.', ['E1']) === 'Tu expliques le rotor de queue. PHRASE-FONCTIONNEMENT');
test('« Mais, il manque… » : pas de « Mais. » seul', fn() =>
    final_ia(12, 'Bien vu. Mais, il manque le grand rotor.', ['E1']) === 'Bien vu. PHRASE-FONCTIONNEMENT');
test('« …, par contre il manque… » : le début reste', fn() =>
    final_ia(12, 'Tu cites les rails, par contre il manque leur rôle.', ['E1']) === 'Tu cites les rails. PHRASE-FONCTIONNEMENT');
test('« …, en revanche, il manque… » : le début reste, sans le mot de liaison', fn() =>
    final_ia(12, 'Tu cites les rails, en revanche, il manque leur rôle.', ['E1']) === 'Tu cites les rails. PHRASE-FONCTIONNEMENT');
test('deux manques dans une phrase : rien de l\'explication ne reste', fn() =>
    final_ia(12, 'Tu cites le rotor de queue. Mais tu ne dis rien du grand rotor qui penche, il manque son rôle.', ['E1']) === 'Tu cites le rotor de queue. PHRASE-FONCTIONNEMENT');
test('deux manques après un début juste : le début reste', fn() =>
    final_ia(12, 'Tu cites les rails, mais tu ne dis rien du guidage, il manque son rôle.', ['E1']) === 'Tu cites les rails. PHRASE-FONCTIONNEMENT');
test('« Tu n\'as cité ni… » : phrase retirée', fn() =>
    final_ia(4, 'Cette idée est fausse. Tu n\'as cité ni le guidon ni la roue avant.', []) === 'Cette idée est fausse. PHRASE-LES-DEUX');
test('« …, mais tu n\'as parlé que… » : la suite part', fn() =>
    final_ia(12, 'Tu cites les rails, mais tu n\'as parlé que de la voie.', ['E1']) === 'Tu cites les rails. PHRASE-FONCTIONNEMENT');
test('« Tu n\'as pas cité… » reste retiré', fn() =>
    final_ia(4, 'Cette idée est fausse. Tu n\'as pas cité la roue.', []) === 'Cette idée est fausse. PHRASE-LES-DEUX');
test('« Tu ne mentionnes pas… » : phrase retirée', fn() =>
    final_ia(6, 'Cette idée est fausse. Tu ne mentionnes pas l\'articulation au milieu.', []) === 'Cette idée est fausse. PHRASE-LES-DEUX');
test('« Il ne cite aucun rotor » : phrase retirée', fn() =>
    final_ia(2, 'Tu parles de l\'hélicoptère. Il ne cite aucun rotor ni leur rôle.', []) === 'Tu parles de l\'hélicoptère. PHRASE-LES-DEUX');
test('« Ta réponse ne décrit pas… » : phrase retirée', fn() =>
    final_ia(2, 'Tu parles de patins. Ta réponse ne décrit pas le rôle des rotors.', []) === 'Tu parles de patins. PHRASE-LES-DEUX');
test('« mais n\'explique pas… » sans sujet : la suite part', fn() =>
    final_ia(0, 'Ton texte parle du train, mais n\'explique pas comment il se dirige.', []) === 'Ton texte parle du train. PHRASE-LES-DEUX');
test('une erreur nommée reste', fn() =>
    final_ia(4, 'Tu dis que les pédales dirigent : cette idée est fausse.', []) === 'Tu dis que les pédales dirigent : cette idée est fausse. PHRASE-LES-DEUX');
// Une phrase qui contient un mot du corrigé absent de la réponse sort, quelle que soit sa tournure.
const CORRIGE_BMX = 'E1 : le guidon ou la roue avant. E2 : le guidon oriente la roue avant, et le vélo part du côté où elle est tournée. X : pédales.';
/** Comment under the threshold, with the answer key and the answer of the student. */
function final_mots(string $commentaire, string $reponse, string $titre = 'BMX', float $note = 4.0): string {
    return notes_sujets::commentaire_final(['note' => $note, 'commentaire' => $commentaire, 'attendus' => [], 'erreurs' => []], 16.0, PHRASES,
        CORRIGE_BMX, $reponse, $titre);
}
test('mot du corrigé que l\'élève n\'a pas écrit : phrase retirée, quelle que soit la tournure', fn() =>
    final_mots('Ton idée est fausse. Regarde plutôt le guidon.', 'Ce sont les pédales.') === 'Ton idée est fausse. PHRASE-LES-DEUX');
test('mot du corrigé que l\'élève a écrit : phrase gardée', fn() =>
    final_mots('Tu cites le guidon, c\'est juste.', 'C\'est le guidon.') === 'Tu cites le guidon, c\'est juste. PHRASE-LES-DEUX');
test('majuscule, accent, pluriel et article collé ne trompent pas', fn() =>
    final_mots('Tu parles bien de l\'orientation.', 'Les ORIENTATIONS comptent.') === 'Tu parles bien de l\'orientation. PHRASE-LES-DEUX');
test('le nom du système reste permis', fn() =>
    final_mots('Tu parles du vélo.', 'Il roule.', 'BMX (vélo)') === 'Tu parles du vélo. PHRASE-LES-DEUX');
test('une phrase sans mot du corrigé reste', fn() =>
    final_mots('Cette idée est fausse.', 'Le moteur.') === 'Cette idée est fausse. PHRASE-LES-DEUX');
test('au seuil, rien n\'est retiré : la réponse est validée', fn() =>
    final_mots('Le guidon oriente la roue.', 'Il tourne.', 'BMX', 16.0) === 'Le guidon oriente la roue.');
test('les idées fausses du corrigé (après « X : ») ne font pas sortir une phrase', fn() =>
    final_mots('Regarde tes pédales.', 'Il roule.') === 'Regarde tes pédales. PHRASE-LES-DEUX');
test('sans corrigé transmis, le commentaire reste', fn() =>
    final_ia(4, 'Regarde plutôt le guidon.', []) === 'Regarde plutôt le guidon. PHRASE-LES-DEUX');

test('plafond : E2 absent, 18 ramené à 14', function() {
    $lu = notes_sujets::lire_reponse_ia('{"attendus": ["E1"], "erreurs": [], "note": 18, "commentaire": "Oui."}');
    return $lu['note'] === 14.0 && $lu['note_ia'] === 18.0;
});
test('plafond : E1 absent, 18 ramené à 14', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E2"], "note": 18, "commentaire": "Oui."}')['note'] === 14.0);
test('plafond : aucun E, 18 ramené à 14', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": [], "note": 18, "commentaire": "Oui."}')['note'] === 14.0);
test('plafond : E1 et E2 présents, note gardée', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 18, "commentaire": "Oui."}')['note'] === 18.0);
test('plafond : E1 et E2 dans un même élément, note gardée', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E1 et E2"], "note": 18, "commentaire": "Oui."}')['note'] === 18.0);
test('plafond : une note déjà basse ne change pas', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E1"], "note": 12, "commentaire": "Oui."}')['note'] === 12.0);
test('plafond : E1 et E2 présents, note gardée', fn() =>
    notes_sujets::lire_reponse_ia('{"attendus": ["E1", "E2"], "note": 18, "commentaire": "Oui."}')['note'] === 18.0);
test('plafond : 18 sans E2 ne valide pas et dit ce qui manque', function() {
    $lu = notes_sujets::lire_reponse_ia('{"attendus": ["E1"], "note": 18, "commentaire": "Tu cites les pattes."}');
    return notes_sujets::commentaire_final($lu, 16.0, PHRASES) === 'Tu cites les pattes. PHRASE-FONCTIONNEMENT';
});

// Language part: total grade, scale of a subject, validation, attempts that count.
test('total ROB4 fond 18 sans langue', fn() => notes_sujets::note_totale([18.0, 18.0], 0.0, 2.0) === 16.2);
test('total fond 17 + 0,67, arrondi au dixième', fn() => notes_sujets::note_totale([17.0, 17.0], 0.67, 2.0) === 16.0);
test('Un élève : 11,97 affiché 12 compte 12 (seuil 12 atteint)', fn() => notes_sujets::note_totale([12.19, 12.19], 1.0, 2.0) === 12.0);
test('total fond incomplet + 2', fn() => notes_sujets::note_totale([14.0, 14.0], 2.0, 2.0) === 14.6);
// mod_gestionprojet request 56, checked here 10/12: a copy with no right content gets no language point.
test('fond 0 : aucun point de langue (total 0)', fn() => notes_sujets::note_totale([0.0, 0.0], 1.17, 2.0) === 0.0);
test('fond 0 sur un seul sujet : la langue compte', fn() => notes_sujets::note_totale([0.0, 10.0], 1.0, 2.0) === 5.5);
test('langue_comptee : non quand tout le fond vaut 0', fn() => notes_sujets::langue_comptee([0.0, 0.0]) === false);
test('langue_comptee : oui dès qu\'un sujet a des points', fn() => notes_sujets::langue_comptee([0.0, 0.5]) === true);
test('langue_comptee : non sans aucune réponse', fn() => notes_sujets::langue_comptee([]) === false);
test('total sans langue = moyenne', fn() => notes_sujets::note_totale([14.0, 18.0], null, 2.0) === 16.0);
test('total note manquante', fn() => notes_sujets::note_totale([14.0, null], 1.0, 2.0) === null);
test('total sans sujet', fn() => notes_sujets::note_totale([], 1.0, 2.0) === null);
test('total moyenne non arrondie avant', fn() => notes_sujets::note_totale([10.0, 10.0, 11.0], 1.0, 2.0) === 10.3);
test('échelle 17 sur 18', fn() => notes_sujets::sur_echelle(17.0, 2.0) === 15.3);
test('échelle sans langue', fn() => notes_sujets::sur_echelle(17.0, 0.0) === 17.0);
test('juste sauf langue', fn() => notes_sujets::juste_sauf_langue([17.0, 18.0], 15.97, 16.0));
test('pas juste : un sujet sous le seuil', fn() => !notes_sujets::juste_sauf_langue([14.0, 18.0], 14.9, 16.0));
test('pas « sauf langue » si validé', fn() => !notes_sujets::juste_sauf_langue([18.0, 18.0], 16.2, 16.0));
test('pas « sauf langue » sans sujet', fn() => !notes_sujets::juste_sauf_langue([], 10.0, 16.0));
test('ancienne tentative ne compte pas', fn() => !notes_sujets::compte(null, 2.0));
test('même réglage compte', fn() => notes_sujets::compte('2.00', 2.0));
test('réglage changé ne compte pas', fn() => !notes_sujets::compte('2.00', 5.0));
test('langue désactivée compte avec 0', fn() => notes_sujets::compte('0.00', 0.0));
test('réglage : langue désactivée', fn() => notes_sujets::reglage_langue((object) ['langue_enabled' => 0, 'langue_points' => 2]) === 0.0);
test('réglage : 2 points', fn() => notes_sujets::reglage_langue((object) ['langue_enabled' => 1, 'langue_points' => '2.00']) === 2.0);

// Request 7: the words of the discipline expected are part of the answer key, placed before it so that "X :" never frees them.
test('avec_lexique : le lexique passe avant le corrigé', fn() =>
    notes_sujets::avec_lexique('E1 : a. X : b.', 'pivot, transmettre') === "pivot, transmettre\nE1 : a. X : b.");
test('avec_lexique : sans lexique, le corrigé seul', fn() => notes_sujets::avec_lexique('E1 : a.', ' ') === 'E1 : a.');
test('mot du lexique que l\'élève n\'a pas écrit : phrase retirée, même avec un X dans le corrigé', fn() =>
    notes_sujets::commentaire_final(['note' => 4.0, 'commentaire' => 'Pense au mot transmission.', 'attendus' => [], 'erreurs' => []],
        16.0, PHRASES, notes_sujets::avec_lexique(CORRIGE_BMX, 'transmission'), 'Ce sont les pédales.', 'BMX')
    === 'PHRASE-LES-DEUX');

// Request 16: attempts and a single final submission.
test('empreinte : mêmes réponses, même réglage → même empreinte', fn() =>
    notes_sujets::empreinte(['a', 'b'], 2.0) === notes_sujets::empreinte(['a', 'b'], 2.0));
test('empreinte : un espace de plus la change', fn() =>
    notes_sujets::empreinte(['a', 'b'], 2.0) !== notes_sujets::empreinte(['a', 'b '], 2.0));
test('empreinte : l\'ordre des sujets compte', fn() =>
    notes_sujets::empreinte(['a', 'b'], 2.0) !== notes_sujets::empreinte(['b', 'a'], 2.0));
test('empreinte : le réglage de langue compte', fn() =>
    notes_sujets::empreinte(['a', 'b'], 2.0) !== notes_sujets::empreinte(['a', 'b'], 3.0));
test('note_finale : la finale', fn() => notes_sujets::note_finale(12.5, null) === 12.5);
test('note_finale : le professeur sans finale', fn() => notes_sujets::note_finale(null, 14.0) === 14.0);
test('note_finale : le professeur gagne, même plus bas', fn() => notes_sujets::note_finale(18.0, 9.0) === 9.0);
test('note_finale : rien', fn() => notes_sujets::note_finale(null, null) === null);
// Request 17: the teacher grade stands until a final correction handed in after it.
test('finale_remplace_prof : finale rendue après la note du professeur', fn() => notes_sujets::finale_remplace_prof(1000, 999) === true);
test('finale_remplace_prof : finale rendue avant (corrigée après)', fn() => notes_sujets::finale_remplace_prof(998, 999) === false);
test('finale_remplace_prof : même seconde, le professeur garde la main', fn() => notes_sujets::finale_remplace_prof(999, 999) === false);
// D-050: only spelling, accents, punctuation, case or spaces changed: the content grade is kept.
test('texte_normalise : accents, ponctuation, majuscules et espaces ignorés',
    fn() => notes_sujets::texte_normalise('Ma poutre doit résister a cet effort   . Cette forme')
        === notes_sujets::texte_normalise("ma poutre doit resister à cet effort, cette forme!"));
test('texte_normalise : apostrophes et œ', fn() => notes_sujets::texte_normalise("L’effort du cœur") === 'l effort du coeur');
test('texte_normalise : un mot changé compte', fn() => notes_sujets::texte_normalise('la poutre plie')
    !== notes_sujets::texte_normalise('la poutre casse'));
test('texte_normalise : une lettre ajoutée compte', fn() => notes_sujets::texte_normalise('rsister')
    !== notes_sujets::texte_normalise('résister'));
$ctx = ['corrige' => 'E1 : la semelle.', 'lexique' => 'semelle', 'contenu' => 'Explique', 'theme' => '', 'seuil' => 12.0];
test('empreinte_fond : même texte normalisé, même empreinte',
    fn() => notes_sujets::empreinte_fond('Résister a cet effort.', $ctx) === notes_sujets::empreinte_fond('resister à cet effort', $ctx));
test('empreinte_fond : corrigé changé, autre empreinte',
    fn() => notes_sujets::empreinte_fond('Résister', $ctx) !== notes_sujets::empreinte_fond('Résister', ['corrige' => 'E1 : autre.'] + $ctx));
test('empreinte_fond : seuil changé, autre empreinte',
    fn() => notes_sujets::empreinte_fond('Résister', $ctx) !== notes_sujets::empreinte_fond('Résister', ['seuil' => 14.0] + $ctx));
$precedents = [
    [['sujetid' => 11, 'note' => 10.0, 'empreinte_fond' => 'bbb']],
    [['sujetid' => 11, 'note' => 12.0, 'empreinte_fond' => 'aaa'], ['sujetid' => 12, 'note' => 8.0, 'empreinte_fond' => 'ccc']],
    [['sujetid' => 11, 'note' => 4.0, 'empreinte_fond' => 'aaa']],
];
test('fond_repris : la plus récente évaluation du même sujet et de même empreinte',
    fn() => (notes_sujets::fond_repris($precedents, 11, 'aaa')['note'] ?? null) === 12.0);
test('fond_repris : autre sujet, pas de reprise', fn() => notes_sujets::fond_repris($precedents, 13, 'aaa') === null);
test('fond_repris : empreinte inconnue, pas de reprise', fn() => notes_sujets::fond_repris($precedents, 11, 'zzz') === null);
test('fond_repris : sujet vide jamais repris',
    fn() => notes_sujets::fond_repris([[['sujetid' => 11, 'note' => 0.0, 'vide' => true, 'empreinte_fond' => 'aaa']]], 11, 'aaa') === null);

test('retour en trois parties lu', function () {
    $lu = notes_sujets::lire_reponse_ia('{"attendus":["E1"],"erreurs":[],"note":12,"juste":"J.","a_preciser":"P.","piste":"Q ?"}');
    return $lu['juste'] === 'J.' && $lu['a_preciser'] === 'P.' && $lu['piste'] === 'Q ?' && $lu['commentaire'] === 'J. P. Q ?';
});
test('ancien format : le commentaire devient la partie juste', function () {
    $lu = notes_sujets::lire_reponse_ia('{"attendus":[],"erreurs":[],"note":5,"commentaire":"C."}');
    return $lu['juste'] === 'C.' && $lu['a_preciser'] === '' && $lu['piste'] === '' && $lu['commentaire'] === 'C.';
});
test('final review 1 : rien de juste, mais à préciser et une piste : accepté', function () {
    $lu = notes_sujets::lire_reponse_ia('{"attendus":[],"erreurs":[],"note":3,"juste":"","a_preciser":"Tu ne dis rien de ta section.","piste":"Q ?"}');
    return $lu['juste'] === '' && $lu['a_preciser'] === 'Tu ne dis rien de ta section.' && $lu['commentaire'] === 'Tu ne dis rien de ta section. Q ?';
});
test('aucune partie ni commentaire : refusé', function () {
    try {
        notes_sujets::lire_reponse_ia('{"attendus":[],"erreurs":[],"note":5,"juste":"","a_preciser":"","piste":""}');
    } catch (\UnexpectedValueException $e) {
        return true;
    }
    return false;
});

const CORRIGE_POUTRE = 'E1 : la semelle du haut est comprimée. E2 : celle du bas est tendue.';
const PERMIS_POUTRE = 'Ma section en I. Explique pourquoi ta poutre résiste à la flexion.';
/** Final feedback under the threshold, for the beam. */
function retour_poutre(string $piste, float $note = 8.0, array $erreurs = []): array {
    return notes_sujets::retour_final(['note' => $note, 'juste' => 'Tu décris ta section en I.', 'a_preciser' => 'Tu ne dis pas ce qui se passe.',
        'piste' => $piste, 'commentaire' => '', 'attendus' => ['E1'], 'erreurs' => $erreurs], 16.0, PHRASES, CORRIGE_POUTRE, PERMIS_POUTRE);
}
test('retour_final : une piste qui donne un mot du corrigé est remplacée par la phrase d\'aide', fn() =>
    retour_poutre('Pense à la partie comprimée.')['piste'] === 'PHRASE-FONCTIONNEMENT');
test('retour_final : une piste avec les mots de l\'énoncé est gardée', fn() =>
    retour_poutre('Que se passe-t-il quand ta poutre résiste à la flexion ?')['piste'] === 'Que se passe-t-il quand ta poutre résiste à la flexion ?');
test('retour_final : le commentaire met les trois parties bout à bout', function () {
    $r = retour_poutre('Que se passe-t-il quand ta poutre résiste ?');
    return $r['commentaire'] === 'Tu décris ta section en I. Tu ne dis pas ce qui se passe. Que se passe-t-il quand ta poutre résiste ?';
});
test('retour_final : au-dessus du seuil sans erreur, la partie juste seule', function () {
    $r = retour_poutre('Que se passe-t-il ?', 18.0);
    return $r['juste'] === 'Tu décris ta section en I.' && $r['a_preciser'] === '' && $r['piste'] === '';
});
test('retour_final : au-dessus du seuil avec une erreur X, la partie à préciser reste', fn() =>
    retour_poutre('Que se passe-t-il ?', 18.0, ['X1'])['a_preciser'] === 'Tu ne dis pas ce qui se passe.');
test('final review 2 : au-dessus du seuil, à préciser ne donne pas non plus un mot du corrigé', fn() =>
    notes_sujets::retour_final(['note' => 18.0, 'juste' => 'Tu décris ta section en I.', 'a_preciser' => 'Cette idée est fausse : celle du bas est tendue.',
        'piste' => '', 'commentaire' => '', 'attendus' => ['E1'], 'erreurs' => ['X1']], 16.0, PHRASES, CORRIGE_POUTRE, PERMIS_POUTRE)['a_preciser'] === '');
test('filtrer : retire la phrase qui contient un mot du corrigé non écrit', fn() =>
    notes_sujets::filtrer('Bien. Pense à la traction.', 'E1 : traction.', 'Ma poutre.') === 'Bien.');

// Request 23 (11/12/2026): the student may read a success percentage instead of the grade out of 20.
test('pourcentage : 12,4/20 donne 62', fn() => notes_sujets::pourcent(12.4) === 62);
test('pourcentage : 12/20 donne 60, 20 donne 100, 0 donne 0', fn() =>
    notes_sujets::pourcent(12.0) === 60 && notes_sujets::pourcent(20.0) === 100 && notes_sujets::pourcent(0.0) === 0);
test('pourcentage : sous le seuil, jamais arrondi au seuil (11,9 donne 59, pas 60)', fn() => notes_sujets::pourcent(11.9) === 59);
test('pourcentage : 19,99 ne donne pas 100', fn() => notes_sujets::pourcent(19.99) === 99);
test('pourcentage : pas d\'erreur de virgule flottante (13,8 donne 69 ; 11,6 donne 58)', fn() =>
    notes_sujets::pourcent(13.8) === 69 && notes_sujets::pourcent(11.6) === 58 && notes_sujets::pourcent(8.2) === 41);
test('pourcentage : autre échelle (1,3 sur 2 donne 65 ; 12 sur 18 donne 66)', fn() =>
    notes_sujets::pourcent(1.3, 2.0) === 65 && notes_sujets::pourcent(12.0, 18.0) === 66);
test('pourcentage : borné entre 0 et 100', fn() => notes_sujets::pourcent(21.0) === 100 && notes_sujets::pourcent(-1.0) === 0);
test('pourcentage : une échelle nulle est refusée, pas de faux résultat', function() {
    try {
        notes_sujets::pourcent(5.0, 0.0);
    } catch (\InvalidArgumentException $e) {
        return true;
    }
    return false;
});
test('pourcentage : seuil entier de 1 à 20, atteint si et seulement si le pourcentage atteint celui du seuil', function() {
    for ($seuil = 1; $seuil <= 20; $seuil++) {
        for ($dix = 0; $dix <= 200; $dix++) {
            $note = $dix / 10;
            if (($note >= $seuil) !== (notes_sujets::pourcent($note) >= notes_sujets::pourcent((float) $seuil))) {
                return false;
            }
        }
    }
    return true;
});

test('pourcentage affiché : seuil 12,5 (62 %), 12,4 se lit 61 et 12,5 se lit 62', fn() =>
    notes_sujets::pourcent_affiche(12.4, 12.5) === 61 && notes_sujets::pourcent_affiche(12.5, 12.5) === 62);
test('pourcentage affiché : seuil entier, rien ne change (11,9 donne 59 ; 12,4 donne 62)', fn() =>
    notes_sujets::pourcent_affiche(11.9, 12.0) === 59 && notes_sujets::pourcent_affiche(12.4, 12.0) === 62);
test('pourcentage affiché : jamais négatif (seuil 0,1)', fn() => notes_sujets::pourcent_affiche(0.0, 0.1) === 0);

// Request 23, gauge (11/12/2026): a bar filled to the success percentage, with a mark at the threshold.
test('jauge : 9/20 pour un seuil de 12 : 45 %, repère à 60 %, pas atteint', function() {
    $j = notes_sujets::jauge(9.0, 12.0);
    return $j['valeur'] === 45 && $j['seuil'] === 60 && $j['ok'] === false && $j['ancre'] === 'middle' && $j['bornes'] === true;
});
test('jauge : 17,2/20 pour un seuil de 12 : 86 %, atteint', function() {
    $j = notes_sujets::jauge(17.2, 12.0);
    return $j['valeur'] === 86 && $j['seuil'] === 60 && $j['ok'] === true;
});
test('jauge : sous le seuil, le remplissage reste avant le repère (11,96 pour 12)', function() {
    $j = notes_sujets::jauge(11.96, 12.0);
    return $j['valeur'] === 59 && $j['ok'] === false;
});
test('jauge : seuil haut (18), le texte du repère s\'aligne à droite et les bornes sont cachées', function() {
    $j = notes_sujets::jauge(10.0, 18.0);
    return $j['seuil'] === 90 && $j['ancre'] === 'end' && $j['bornes'] === false;
});
test('jauge : seuil bas (2), le texte du repère s\'aligne à gauche', function() {
    $j = notes_sujets::jauge(10.0, 2.0);
    return $j['seuil'] === 10 && $j['ancre'] === 'start' && $j['bornes'] === false && $j['ok'] === true;
});

echo $failures ? "\n{$failures} échec(s)\n" : "\nTout est vert\n";
exit($failures ? 1 : 0);
