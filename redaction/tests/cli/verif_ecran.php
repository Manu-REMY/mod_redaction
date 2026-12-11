<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * CLI check of the student screen of the assigned subjects mode (no PHPUnit needed).
 *
 * Usage: php verif_ecran.php [--dump=/existing/dir]
 * It creates a throw-away course, activities, groups and users, then removes them. The provider is
 * simulated and the activities use a provider name no real API answers to: no AI call can happen.
 * With --dump the rendered screen of each state is saved as HTML, to be photographed afterwards.
 *
 * @package    mod_redaction
 * @copyright  2026 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

$dir = __DIR__;
$configfile = null;
while ($dir !== dirname($dir)) {
    if (is_readable($dir . '/config.php') && is_readable($dir . '/version.php') && is_dir($dir . '/lib')) {
        $configfile = $dir . '/config.php';
        break;
    }
    $dir = dirname($dir);
}
if ($configfile === null) {
    fwrite(STDERR, "config.php not found\n");
    exit(2);
}
require($configfile);
require_once($CFG->dirroot . '/mod/redaction/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/enrollib.php');

use mod_redaction\ai_evaluator;
use mod_redaction\ai_provider\provider_interface;

/** Provider that plays back prepared answers and keeps every prompt. */
class fournisseur_simule implements provider_interface {
    /** @var array Answers to play back. */
    public array $reponses = [];
    /** @var array Prompts received. */
    public array $appels = [];

    public function get_name(): string {
        return 'simule';
    }

    public function get_models(): array {
        return ['simule'];
    }

    public function get_default_model(): string {
        return 'simule';
    }

    public function evaluate(string $systemprompt, string $userprompt, string $model, int $maxtokens): array {
        $this->appels[] = ['system' => $systemprompt, 'user' => $userprompt];
        if (!$this->reponses) {
            throw new \RuntimeException('Simulated provider has no answer left');
        }
        $reponse = array_shift($this->reponses);
        if ($reponse instanceof \Throwable) {
            throw $reponse;
        }
        return ['content' => $reponse, 'prompt_tokens' => 10, 'completion_tokens' => 5];
    }

    public function estimate_tokens(string $text): int {
        return 1;
    }

    public function test_connection(): array {
        return ['success' => true, 'message' => ''];
    }
}

$failures = 0;
$check = function (string $label, bool $ok) use (&$failures): void {
    echo ($ok ? 'PASS' : 'FAIL') . '  ' . $label . "\n";
    if (!$ok) {
        $failures++;
    }
};

/** JSON answer of the simulated AI for one subject. */

/**
 * These checks grade the same text again on purpose: each correction stands for a new text, so the content grade of an
 * earlier one is never taken over (D-050 has its own checks in verif_finale.php).
 */
function oublier_fond(int $evaluationid): void {
    global $DB;
    $submissionid = (int) $DB->get_field('redaction_ai_evaluations', 'submissionid', ['id' => $evaluationid]);
    foreach ($DB->get_records('redaction_ai_evaluations', ['submissionid' => $submissionid], '', 'id, sujets_json') as $e) {
        $details = json_decode((string) $e->sujets_json, true);
        if (is_array($details)) {
            $DB->set_field('redaction_ai_evaluations', 'sujets_json',
                json_encode(array_map(fn($d) => is_array($d) ? array_diff_key($d, ['empreinte_fond' => 1]) : $d, $details),
                    JSON_UNESCAPED_UNICODE), ['id' => $e->id]);
        }
    }
}
function ia(float $note, string $commentaire): string {
    return json_encode(['attendus' => ['E1', 'E2'], 'note' => $note, 'commentaire' => $commentaire]);
}

/** JSON answer of the simulated AI about the language. */
function langue_ia(array $paliers, array $fautes = [], array $remarques = []): string {
    [$o, $s, $l, $g] = $paliers;
    return json_encode(['orthographe' => ['palier' => $o, 'fautes' => $fautes], 'syntaxe' => ['palier' => $s, 'remarques' => $remarques],
        'lexique' => ['palier' => $l], 'organisation' => ['palier' => $g]], JSON_UNESCAPED_UNICODE);
}

/** Calls a student service as a user and returns the result, or the exception. */
function appeler(int $userid, callable $f) {
    \core\session\manager::set_user(core_user::get_user($userid));
    try {
        return $f();
    } catch (\Throwable $e) {
        return $e;
    }
}

/** Removes the adhoc tasks of the evaluations of a submission, so nothing else can pick them up. */
function retirer_taches(int $submissionid): int {
    global $DB;
    $n = 0;
    $ids = $DB->get_fieldset_select('redaction_ai_evaluations', 'id', 'submissionid = ?', [$submissionid]);
    foreach ($DB->get_records('task_adhoc', ['classname' => '\mod_redaction\task\evaluate_submission']) as $tache) {
        if (in_array((int) (json_decode($tache->customdata)->evaluationid ?? 0), array_map('intval', $ids), true)) {
            $DB->delete_records('task_adhoc', ['id' => $tache->id]);
            $n++;
        }
    }
    return $n;
}

$dump = null;
foreach ($argv as $arg) {
    if (strpos($arg, '--dump=') === 0) {
        $dump = rtrim(substr($arg, 7), '/');
    }
}

\core\session\manager::set_user(get_admin());
force_current_language('fr');

$now = time();
$sim = new fournisseur_simule();
ai_evaluator::$fournisseurtest = $sim;
$course = null;
$users = [];
$olddelay = get_config('mod_redaction', 'ai_auto_apply_delay');
$studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$moduleid = (int) $DB->get_field('modules', 'id', ['name' => 'redaction'], MUST_EXIST);
$rids = [];

try {
    $course = create_course((object) [
        'fullname' => 'verif_ecran temporaire',
        'shortname' => 'verif_ecran_' . $now,
        'category' => core_course_category::get_default()->id,
    ]);

    $id = redaction_add_instance((object) [
        'course' => $course->id, 'name' => 'verif_ecran temporaire', 'intro' => '', 'introformat' => FORMAT_HTML,
        'ai_enabled' => 1, 'ai_provider' => 'simule', 'training_enabled' => 1, 'ai_auto_apply' => 1, 'group_submission' => 1,
        'training_max_attempts' => 5, 'sujets_enabled' => 1, 'sujets_par_groupe' => 2, 'sujets_seuil' => 16, 'langue_enabled' => 0,
    ]);
    $rids[] = $id;
    $cmid = add_course_module((object) [
        'course' => $course->id, 'module' => $moduleid, 'instance' => $id, 'section' => 0, 'groupmode' => SEPARATEGROUPS,
    ]);
    course_add_cm_to_section($course->id, $cmid, 0);
    $redaction = $DB->get_record('redaction', ['id' => $id], '*', MUST_EXIST);
    $cm = get_coursemodule_from_id('redaction', $cmid, 0, false, MUST_EXIST);
    $context = context_module::instance($cmid);

    foreach (['A', 'B', 'C', 'D'] as $lettre) {
        $uid = user_create_user((object) [
            'username' => 'verifecr' . strtolower($lettre) . $now, 'firstname' => 'Eleve' . $lettre, 'lastname' => 'Test' . $lettre,
            'email' => "verifecr{$lettre}{$now}@example.invalid", 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
        ], false, false);
        $users[$lettre] = $uid;
        enrol_try_internal_enrol($course->id, $uid, $studentrole);
    }
    [$a, $b, $c, $d] = array_values($users);

    $g1 = (int) groups_create_group((object) ['courseid' => $course->id, 'name' => '9Z-GRP01']);
    $g2 = (int) groups_create_group((object) ['courseid' => $course->id, 'name' => '9Z-GRP02']);
    groups_add_member($g1, $a);
    groups_add_member($g1, $b);
    groups_add_member($g2, $c);

    // Four subjects, attributed by hand so the groups share none: attribution itself is checked elsewhere.
    $ids = [];
    for ($i = 1; $i <= 4; $i++) {
        $ids[$i] = $DB->insert_record('redaction_sujet', (object) [
            'redactionid' => $redaction->id, 'sortorder' => $i, 'titre' => 'Systeme' . $i,
            'contenu' => '<p>Enonce' . $i . ' <a href="https://example.invalid/anim' . $i . '">animation</a></p>', 'contenuformat' => FORMAT_HTML,
            'corrige' => 'Corrigesecret' . $i . ' : le gouvernail pivote.', 'timecreated' => $now, 'timemodified' => $now,
        ]);
    }
    foreach ([$g1 => [1, 2], $g2 => [3, 4]] as $groupe => $rangs) {
        foreach ($rangs as $rang => $i) {
            $DB->insert_record('redaction_sujet_groupe', (object) [
                'redactionid' => $redaction->id, 'groupid' => $groupe, 'sujetid' => $ids[$i], 'rang' => $rang + 1, 'timecreated' => $now,
            ]);
        }
    }
    $sujets1 = \mod_redaction\sujets::du_groupe($redaction, $g1);
    $sujets2 = \mod_redaction\sujets::du_groupe($redaction, $g2);
    $s1 = array_values($sujets1);
    $horsg1 = array_values(array_diff(array_keys($DB->get_records('redaction_sujet', ['redactionid' => $redaction->id])), array_keys($sujets1)));
    $check('the group has two subjects and two are foreign to it', count($sujets1) === 2 && count($horsg1) === 2);

    $save = fn(int $uid, int $sujetid, string $texte) => appeler($uid, fn() => \mod_redaction\external\save_sujet_reponse::execute($cmid, $sujetid, $texte));
    $submit = fn(int $uid) => appeler($uid, fn() => \mod_redaction\external\submit_sujets::execute($cmid));
    $status = fn(int $uid, int $subid) => appeler($uid, fn() => \mod_redaction\external\get_evaluation_status::execute($cmid, $subid));
    $rendre = function (int $uid) use ($redaction, $cm, $context, $g1, $DB, $OUTPUT, $PAGE) {
        \core\session\manager::set_user(core_user::get_user($uid));
        $PAGE->set_url('/mod/redaction/view.php', ['id' => $cm->id]);
        $PAGE->set_context($context);
        $output = $PAGE->get_renderer('core');
        $submission = redaction_get_or_create_submission($redaction, $g1, $uid);
        $redaction = $DB->get_record('redaction', ['id' => $redaction->id], '*', MUST_EXIST);
        $data = (new \mod_redaction\output\sujets_eleve($redaction, $cm, $context, $submission, $g1))->export_for_template($output);
        return [$data, $output->render_from_template('mod_redaction/sujets_eleve', $data)];
    };
    $enregistrer = function (string $nom, string $html) use ($dump) {
        if ($dump !== null) {
            file_put_contents("{$dump}/{$nom}.html", $html);
        }
    };

    // Without a group.
    $r = $save($d, $s1[0]->id, 'x');
    $check('no group: save refused with group_required', $r instanceof moodle_exception && $r->errorcode === 'group_required');
    $r = $submit($d);
    $check('no group: submit refused with group_required', $r instanceof moodle_exception && $r->errorcode === 'group_required');
    $check('no group: the page message exists', get_string_manager()->string_exists('group_required', 'mod_redaction'));

    // First screen, as two members.
    // The copy created on the first visit carries every field of the table (no "undefined property" on that visit).
    $neuve = redaction_get_or_create_submission($redaction, $g1, $a);
    $check('first visit: the new copy has every field', property_exists($neuve, 'grade_enseignant')
        && property_exists($neuve, 'training_count') && property_exists($neuve, 'grade'));
    $DB->delete_records('redaction_submission', ['id' => $neuve->id]);

    [$da, $ha] = $rendre($a);
    [$db, $hb] = $rendre($b);
    $check('screen: two subjects with their titles and statements', count($da['items']) === 2
        && strpos($ha, 'Systeme') !== false && strpos($ha, 'Enonce') !== false && strpos($ha, 'https://example.invalid/anim') !== false);
    $check('screen: the same screen for both members', $ha === $hb);
    $check('screen: the expected answer never reaches the screen', stripos($ha, 'corrige') === false && stripos($ha, 'Corrigesecret') === false
        && stripos(json_encode($da), 'corrige') === false);
    $check('screen: no inline style', stripos($ha, 'style=') === false);
    $check('screen: no feedback yet, no banner, threshold recalled', !$da['valide'] && !$da['hasindicatif']
        && strpos($ha, 'Il faut au moins 16/20') !== false && strpos($ha, 'Mon avancement') !== false);
    $check('screen: no grade yet, five attempts left', !$da['hasnote'] && $da['restants'] === 5);
    // Proposal C (17/11/2026): the steps, the feedback dots, the button of the current step filled, the final locked.
    $utilises = fn(int $n, int $m) => get_string('sujets_se_retours_utilises', 'mod_redaction', (object) ['utilises' => $n, 'max' => $m]);
    $check('steps: nothing written, step 1, the feedback button filled, the final locked with its sentence',
        $da['etape'] === 1 && $da['retourplein'] && !$da['finaleplein'] && $da['verrou'] && $da['finaledisabled']
        && count($da['etapes']) === 3 && $da['etapes'][0]['encours'] && $da['etapes'][2]['avenir']
        && strpos($ha, get_string('sujets_se_verrou', 'mod_redaction')) !== false && strpos($ha, 'mod_redaction-se-cadenas') !== false
        && strpos($ha, get_string('sujets_se_finale_aide', 'mod_redaction')) === false);
    $check('feedback dots: five, none used', count($da['pastilles']) === 5 && !array_filter($da['pastilles'], fn($p) => $p['utilise'])
        && strpos($ha, $utilises(0, 5)) !== false);
    $enregistrer('1-debut-membre-A', $ha);
    $enregistrer('1-debut-membre-B', $hb);

    // Writing: only the group's own subjects.
    $r = $save($c, $s1[0]->id, 'intrus');
    $check('another group cannot write on these subjects', $r instanceof moodle_exception && $r->errorcode === 'sujets_hors_groupe');
    $r = $save($a, $horsg1[0], 'hors groupe');
    $check('a member cannot write on a subject not attributed to the group', $r instanceof moodle_exception && $r->errorcode === 'sujets_hors_groupe');
    $check('nothing was written by the refused calls', $DB->count_records_sql('SELECT COUNT(1) FROM {redaction_sujet_reponse} rsr JOIN {redaction_submission} rs ON rs.id = rsr.submissionid WHERE rs.redactionid = ?', [$redaction->id]) === 0);
    $r = $save($a, $s1[0]->id, 'Le gouvernail <b>tourne</b> & "dirige"');
    $check('a member saves an answer', is_array($r) && $r['success']);
    $ligne = $DB->get_record('redaction_sujet_reponse', ['sujetid' => $s1[0]->id]);
    $check('the author is recorded, format plain', (int) $ligne->userid === $a && (int) $ligne->contenuformat === (int) FORMAT_PLAIN);
    $r = $save($b, $s1[0]->id, 'Le gouvernail tourne la roue');
    $ligne = $DB->get_record('redaction_sujet_reponse', ['sujetid' => $s1[0]->id]);
    $check('the other member overwrites the same answer and becomes its author', $r['success'] && (int) $ligne->userid === $b
        && $DB->count_records('redaction_sujet_reponse', ['sujetid' => $s1[0]->id]) === 1);
    $save($b, $s1[0]->id, 'Le gouvernail tourne la roue');
    $sub = $DB->get_record('redaction_submission', ['redactionid' => $redaction->id, 'groupid' => $g1]);
    $histo = $DB->get_records('redaction_history', ['submissionid' => $sub->id], 'version_number');
    $savedby = array_map(fn($h) => (int) $h->saved_by, array_values($histo));
    $check('history keeps the author of each save (unchanged text adds nothing)', $savedby === [$a, $b]);
    $derniere = end($histo);
    $check('history records the answers of both subjects', strpos($derniere->contenu, $s1[0]->titre) !== false && strpos($derniere->contenu, $s1[1]->titre) !== false
        && strpos($derniere->contenu, 'la roue') !== false);

    [$da, $ha] = $rendre($a);
    $check('the screen shows the saved answer, escaped, to every member', strpos($ha, 'Le gouvernail tourne la roue') !== false);
    $save($a, $s1[0]->id, 'Texte <script>alert(1)</script>');
    [, $ha2] = $rendre($a);
    $check('an answer with markup is escaped on display', strpos($ha2, '<script>alert') === false && strpos($ha2, '&lt;script&gt;') !== false);
    $save($a, $s1[0]->id, 'Le gouvernail tourne la roue');

    // Submitting with a missing answer.
    $r = $submit($a);
    $sub = $DB->get_record('redaction_submission', ['id' => $sub->id]);
    $check('empty answer: refused with the message, no attempt used', is_array($r) && !$r['success']
        && $r['message'] === get_string('training_error_empty_answer', 'mod_redaction')
        && (int) $sub->training_count === 0 && $DB->count_records('redaction_ai_evaluations', ['submissionid' => $sub->id]) === 0);
    [$da] = $rendre($a);
    $check('empty answer: the button stays usable', !$da['disabled']);

    // Submitting.
    $save($a, $s1[1]->id, 'Le moteur pousse');
    $r = $submit($a);
    $sub = $DB->get_record('redaction_submission', ['id' => $sub->id]);
    $check('submit: queued, one attempt counted', is_array($r) && $r['success'] && $r['evaluationid'] > 0 && (int) $sub->training_count === 1);
    $eval = $DB->get_record('redaction_ai_evaluations', ['id' => $r['evaluationid']]);
    $check('submit: pending evaluation for the group, by the submitting member', $eval->status === 'pending' && (int) $eval->groupid === $g1 && (int) $eval->userid === $a);
    $check('submit: members captured with the evaluation', $DB->count_records('redaction_sujet_membre', ['evaluationid' => $r['evaluationid']]) === 2);
    $r2 = $submit($b);
    $sub = $DB->get_record('redaction_submission', ['id' => $sub->id]);
    $check('the other member cannot submit at the same time, nothing counted twice', is_array($r2) && !$r2['success']
        && $r2['message'] === get_string('training_error_evaluation_pending', 'mod_redaction') && (int) $sub->training_count === 1
        && $DB->count_records('redaction_ai_evaluations', ['submissionid' => $sub->id]) === 1);
    $r3 = $save($b, $s1[1]->id, 'Autre texte');
    $check('writing is refused while the correction runs', is_array($r3) && !$r3['success']
        && $DB->get_field('redaction_sujet_reponse', 'contenu', ['sujetid' => $s1[1]->id]) === 'Le moteur pousse');
    [$da, $ha] = $rendre($b);
    $check('pending: same state for the other member, button disabled and worded', $da['pending'] && $da['disabled']
        && strpos($ha, 'Correction en cours') !== false && strpos($ha, 'disabled') !== false && strpos($ha, 'readonly') !== false);
    $enregistrer('2-correction-en-cours', $ha);
    $check('steps: written, no feedback yet, step 2, the final still locked', $da['etape'] === 2 && $da['verrou']
        && $da['etapes'][0]['fait'] && $da['etapes'][1]['encours']);
    $check('waiting window: in the page, queued for the AI, no result while the correction runs',
        strpos($ha, 'mod_redaction-se-fenetre-attente') !== false && $da['enfile'] && !$da['hasresultat']
        && strpos($ha, get_string('sujets_res_etape_file', 'mod_redaction')) !== false);
    // The timer: estimated time (90 s while the activity has no correction yet) and time already spent, so a reload keeps
    // counting from the request.
    $check("timer: estimate 90 s, time spent from the request ({$da['estimation']}, {$da['ecoule']})",
        $da['estimation'] === 90 && $da['ecoule'] >= 0 && $da['ecoule'] <= 30
        && strpos($ha, 'data-estimation="90"') !== false && strpos($ha, 'mod_redaction-se-chrono') !== false);
    $st = $status($b, $sub->id);
    $check('get_evaluation_status gives the pending state to a member', is_array($st) && $st['status'] === 'pending');
    $st = $status($c, $sub->id);
    $check('get_evaluation_status refuses another group', $st instanceof \required_capability_exception);

    // Correction: 12 and 10, not validated.
    retirer_taches($sub->id);
    $sim->reponses = [ia(12, 'Tu as vu la roue.'), ia(10, 'Il manque le role du moteur.')];
    oublier_fond((int) $eval->id);
    ai_evaluator::process_evaluation((int) $eval->id);
    $eval = $DB->get_record('redaction_ai_evaluations', ['id' => $eval->id]);
    $check("correction applied (found {$eval->status} {$eval->error_message})", $eval->status === 'applied');
    $st = $status($a, $sub->id);
    $check('get_evaluation_status gives applied and a grade', is_array($st) && $st['status'] === 'applied' && $st['grade'] !== null);
    [$da, $ha] = $rendre($a);
    [$db, $hb] = $rendre($b);
    // Request 16: an attempt gives an indication, never the grade of the copy.
    $check('after correction: same indication and state for both members', $ha === $hb && !$da['hasnote'] && $da['hasindicatif']
        && !$da['atteint'] && $da['restants'] === 4);
    $check('after correction: orange banner, grade out of 20, comments with the subject title', strpos($ha, 'mod_redaction-se-ko') !== false
        && strpos($ha, '/20') !== false && strpos($ha, 'Tu as vu la roue.') !== false && strpos($ha, 'Il manque le role du moteur.') === false && strpos($ha, 'Systeme') !== false);
    $check("timer: estimate from the corrections of the activity, never under 30 s ({$da['estimation']})", $da['estimation'] === 30
        && $da['ecoule'] === 0);
    $check('after correction: still editable, button usable', !$da['pending'] && !$da['disabled'] && strpos($ha, 'readonly') === false);
    $check('language off: no language block, subjects on 20', strpos($ha, 'mod_redaction-langue') === false && strpos($ha, '12/20') !== false);
    $check('steps: a feedback under the threshold, still step 2, the final unlocked but not filled', $da['etape'] === 2
        && !$da['verrou'] && !$da['finaledisabled'] && $da['retourplein'] && !$da['finaleplein']
        && strpos($ha, get_string('sujets_se_verrou', 'mod_redaction')) === false && strpos($ha, $utilises(1, 5)) !== false);
    $check('window: the feedback under the threshold, what works in its blue frame, back to the copy',
        $da['hasresultat'] && $da['resultat']['estretour'] && $da['resultat']['hasva'] && !$da['proposerremise']
        && strpos($ha, 'mod_redaction-se-fenetre-resultat') !== false && strpos($ha, 'mod_redaction-se-va') !== false
        && strpos($ha, get_string('sujets_res_retourner', 'mod_redaction')) !== false);
    $check('window: an answer key without E1, E2… gives no count', !$da['resultat']['hascompteur']
        && strpos($ha, 'mod_redaction-se-compteur') === false);
    $enregistrer('3-note-sous-le-seuil', $ha);

    // Failure: correction pending, attempt given back.
    $save($a, $s1[1]->id, 'Le moteur pousse le bateau');
    $r = $submit($b);
    $check('second attempt counted', is_array($r) && $r['success'] && (int) $DB->get_field('redaction_submission', 'training_count', ['id' => $sub->id]) === 2);
    retirer_taches($sub->id);
    $sim->reponses = [new \RuntimeException('Provider down')];
    oublier_fond((int) $r['evaluationid']);
    ai_evaluator::process_evaluation((int) $r['evaluationid']);
    [$da, $ha] = $rendre($a);
    $check('failed: attempt given back, "correction en attente" shown, indication kept', $da['echec'] && !$da['pending'] && $da['restants'] === 4
        && $da['hasindicatif'] && strpos($ha, 'Correction en attente') !== false);
    $check('window: a failed correction says the attempt is given back', $da['hasresultat'] && $da['resultat']['estechec']
        && $da['resultat']['ligne'] === get_string('sujets_res_echec', 'mod_redaction')
        && strpos($ha, s(get_string('sujets_res_echec', 'mod_redaction'))) !== false);
    $enregistrer('4-correction-en-attente', $ha);

    // Validated.
    $r = $submit($a);
    retirer_taches($sub->id);
    $sim->reponses = [ia(18, 'Parfait.'), ia(17, 'Presque parfait.')];
    oublier_fond((int) $r['evaluationid']);
    ai_evaluator::process_evaluation((int) $r['evaluationid']);
    [$da, $ha] = $rendre($b);
    $check('threshold reached on this feedback: blue banner, said to be validated only by the final version', $da['atteint'] && !$da['valide']
        && strpos($ha, 'mod_redaction-se-ok') !== false && strpos($ha, get_string('sujets_se_atteint', 'mod_redaction', 'fragile')) !== false);
    $check('validated: text stays editable while attempts remain', !$da['disabled'] && $da['restants'] === 3 && strpos($ha, 'readonly') === false);
    $check('steps: threshold reached, step 3, the final filled, the feedback button outlined', $da['etape'] === 3
        && $da['finaleplein'] && !$da['retourplein'] && !$da['verrou'] && $da['etapes'][1]['fait'] && $da['etapes'][2]['encours']
        && strpos($ha, $utilises(2, 5)) !== false);
    $check('window at the threshold: offers to hand in, or to improve further with the feedback left',
        $da['hasresultat'] && $da['resultat']['estseuil'] && $da['resultat']['canremettre'] && $da['resultat']['canameliorer']
        && strpos($ha, 'data-action="remettre"') !== false
        && strpos($ha, get_string('sujets_res_ameliorer', 'mod_redaction', 3)) !== false);
    $check('banner at the top: threshold reached, hand in', $da['proposerremise']
        && strpos($ha, 'mod_redaction-se-bandeau-remise') !== false);
    $enregistrer('5-valide', $ha);

    // Nothing changed since that correction: the AI never corrects it again, no attempt counted (Emmanuel, 13/11).
    $avant = (int) $DB->get_field('redaction_submission', 'training_count', ['id' => $sub->id]);
    $evals = $DB->count_records('redaction_ai_evaluations', ['submissionid' => $sub->id]);
    $r = $submit($a);
    $check('unchanged text: attempt refused with the reason, nothing counted, nothing queued', is_array($r) && !$r['success']
        && $r['message'] === get_string('sujets_texte_inchange', 'mod_redaction')
        && (int) $DB->get_field('redaction_submission', 'training_count', ['id' => $sub->id]) === $avant
        && $DB->count_records('redaction_ai_evaluations', ['submissionid' => $sub->id]) === $evals);

    // A member who joins after the best grade has no grade and sees no success.
    $late = user_create_user((object) [
        'username' => 'verifecrl' . $now, 'firstname' => 'EleveL', 'lastname' => 'TestL',
        'email' => "verifecrl{$now}@example.invalid", 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
    ], false, false);
    $users['L'] = $late;
    enrol_try_internal_enrol($course->id, $late, $studentrole);
    groups_add_member($g1, $late);
    [$dl, $hl] = $rendre($late);
    $check('late joiner: no grade, nothing said validated', !$dl['hasnote'] && !$dl['valide'] && strpos($hl, 'Niveau fragile validé') === false);
    [$db2] = $rendre($b);
    $check('the original member keeps the indication of the group', $db2['atteint'] && !$db2['hasnote']);
    $check('the group comments stay shared with the late joiner', $dl['hascommentaires']);
    $enregistrer('7-arrive-apres-la-note', $hl);

    // No attempt left.
    $DB->set_field('redaction_submission', 'training_count', 5, ['id' => $sub->id]);
    [$da, $ha] = $rendre($a);
    $check('no attempt left: button disabled with the reason', $da['disabled'] && $da['restants'] === 0
        && strpos($ha, get_string('training_error_max_attempts_reached', 'mod_redaction')) !== false);
    $enregistrer('6-plus-d-essai', $ha);
    $r = $submit($a);
    $check('no attempt left: submit refused', is_array($r) && !$r['success']);

    // Language part: the teacher turns it on, the attempts start again.
    $data = clone $DB->get_record('redaction', ['id' => $redaction->id], '*', MUST_EXIST);
    $data->instance = $data->id;
    unset($data->id);
    $data->langue_enabled = 1;
    $data->langue_points = 2;
    \core\session\manager::set_user(get_admin());
    redaction_update_instance($data);
    $save($a, $s1[0]->id, 'Le fonctionnemant est simple, sa permet de tourner.');
    $save($a, $s1[1]->id, 'Le moteur et la roue tourne pour aller.');
    $r = $submit($a);
    retirer_taches($sub->id);
    $fautes = [['cite' => 'fonctionnemant', 'correction' => 'fonctionnement', 'type' => 'lexicale', 'fois' => 1],
        ['cite' => 'sa permet', 'correction' => 'ça permet', 'type' => 'homophone', 'fois' => 1],
        ['cite' => 'resisté', 'correction' => 'résisté', 'type' => 'lexicale', 'fois' => 1]];
    $remarques = [['cite' => 'le moteur et la roue tourne', 'type' => 'phrase_mal_construite']];
    $sim->reponses = [ia(17, 'Bien vu.'), ia(18, 'Juste.'), langue_ia(['I', 'S', 'S', 'TS'], $fautes, $remarques)];
    oublier_fond((int) $r['evaluationid']);
    ai_evaluator::process_evaluation((int) $r['evaluationid']);
    [$da, $ha] = $rendre($a);
    $enregistrer('8-langue', $ha);
    $check('language: the levels in words and letters', strpos($ha, 'Insuffisant (I)') !== false && strpos($ha, 'Très satisfaisant (TS)') !== false);
    // 17/11/2026: below TS, what to do to go up, whatever the AI wrote (its advice may be empty or filtered out).
    $progresser = array_column($da['langue']['progresser'] ?? [], 'conseil');
    $check('language: how to go up for each level under TS, nothing for the TS one', count($progresser) === 3
        && in_array(get_string('langue_progresser_orthographe', 'mod_redaction'), $progresser, true)
        && !in_array(get_string('langue_progresser_organisation', 'mod_redaction'), $progresser, true)
        && strpos($ha, s(get_string('langue_progresser_titre', 'mod_redaction'))) !== false);
    $check('language: the window says it too', !empty($da['resultat']['hasprogresser']));
    $check('language: each spelling mistake with its exact form', strpos($ha, 'fonctionnemant') !== false
        && strpos($ha, 'fonctionnement') !== false && strpos($ha, 'ça permet') !== false);
    $check('language: the badly built sentence, quoted, with its kind', strpos($ha, 'le moteur et la roue tourne') !== false
        && strpos($ha, get_string('langue_type_phrase_mal_construite', 'mod_redaction')) !== false);
    $check('language: the invented mistake never reaches the student', strpos($ha, 'resisté') === false
        && strpos($ha, 'introuvable') === false);
    $check('language: points of the attempt', strpos($ha, '1,3/2') !== false);
    $check('language: subjects on 18', strpos($ha, '15,3/18') !== false && strpos($ha, '16,2/18') !== false);
    $check('language: this attempt in detail', strpos($ha, 'Cette tentative') !== false && strpos($ha, '17,1/20') !== false);
    $check('language: threshold reached, no "correct your language" sentence', $da['atteint']
        && strpos($ha, get_string('sujets_langue_empeche', 'mod_redaction')) === false);
    $check('language: no inline style', stripos($ha, 'style=') === false);

    // Request 23 (11/12/2026): with the setting, the student reads success percentages and no grade out of 20 at all.
    $DB->set_field('redaction', 'sujets_pourcent', 1, ['id' => $redaction->id]);
    $redaction->sujets_pourcent = 1;
    [$dp, $hp] = $rendre($a);
    $enregistrer('8b-pourcentage', $hp);
    $check('percentage: no grade out of 20, 18 or 2 left on the screen', strpos($hp, '/20') === false
        && strpos($hp, '/18') === false && strpos($hp, '1,3/2') === false);
    $check('percentage: last feedback 85 %, threshold as a percentage', strpos($hp, "85\u{a0}%") !== false
        && strpos($dp['ligneindicatif'], "85\u{a0}%") !== false && strpos($dp['pasatteint'], '/20') === false
        && strpos($dp['seuilrappel'], "\u{a0}%") !== false);
    $check('percentage: each subject on its own (85 % and 90 %)', array_column($dp['commentaires'], 'note') === ["85\u{a0}%", "90\u{a0}%"]);
    $check('percentage: content 87 %, language 66 %, overall 85 %', strpos($dp['detailtentative'], "87\u{a0}%") !== false
        && strpos($dp['detailtentative'], "66\u{a0}%") !== false && strpos($dp['detailtentative'], "85\u{a0}%") !== false
        && strpos($dp['langue']['titre'], "66\u{a0}%") !== false);
    $check('percentage: the feedback window too', strpos($dp['resultat']['ligne'] ?? '', "85\u{a0}%") !== false
        && strpos($dp['resultat']['ligne'] ?? '/20', '/20') === false);
    $check('percentage: same validation as out of 20', $dp['atteint'] === $da['atteint'] && $dp['valide'] === $da['valide']);
    $check('gauge: filled to 85 %, mark at the threshold, in the panel and in the window', $dp['hasjauge']
        && $dp['jauge']['valeur'] === 85 && $dp['jauge']['seuil'] === \mod_redaction\notes_sujets::pourcent((float) $redaction->sujets_seuil)
        && !empty($dp['resultat']['hasjauge']) && substr_count($hp, 'mod_redaction-se-jauge-svg') === 2
        && strpos($hp, 'width="85%"') !== false && stripos($hp, 'style=') === false);
    $check('gauge: none without the setting', empty($da['hasjauge']) && strpos($ha, 'mod_redaction-se-jauge') === false);
    $DB->set_field('redaction', 'sujets_pourcent', 0, ['id' => $redaction->id]);
    $redaction->sujets_pourcent = 0;

    // Right explanations, but the language keeps the total under the threshold: the student is told.
    $save($a, $s1[1]->id, 'Le moteur et la roue tourne pour aller vite.');
    $r = $submit($a);
    retirer_taches($sub->id);
    $sim->reponses = [ia(17, 'Bien vu.'), ia(17, 'Juste.'), langue_ia(['I', 'I', 'TI', 'TI'], $fautes, $remarques)];
    oublier_fond((int) $r['evaluationid']);
    ai_evaluator::process_evaluation((int) $r['evaluationid']);
    [$da, $ha] = $rendre($a);
    $enregistrer('9-langue-empeche', $ha);
    $check('language keeps it under the threshold: the sentence is shown', strpos($ha, get_string('sujets_langue_empeche', 'mod_redaction')) !== false);
    $check('language keeps it under the threshold: the indication is this feedback, under the threshold', !$da['atteint'] && $da['hasindicatif']);

    // Registration and strings.
    foreach (['mod_redaction_save_sujet_reponse', 'mod_redaction_submit_sujets'] as $nom) {
        $check("service {$nom} is registered", $DB->record_exists('external_functions', ['name' => $nom]));
    }
    $sources = file_get_contents($CFG->dirroot . '/mod/redaction/templates/sujets_eleve.mustache') . file_get_contents($CFG->dirroot . '/mod/redaction/amd/src/sujets.js')
        . file_get_contents($CFG->dirroot . '/mod/redaction/templates/langue_bloc.mustache');
    preg_match_all('/((?:sujets?|langue)_[a-z_]+)(?:,\s*mod_redaction|\',\s*component)/', $sources, $m1);
    preg_match_all("/key: '([a-z_]+)'/", $sources, $m2);
    $manquantes = [];
    foreach (array_unique(array_merge($m1[1], $m2[1])) as $cle) {
        foreach (['en', 'fr'] as $langue) {
            if (!get_string_manager()->string_exists($cle, 'mod_redaction') ||
                    !isset(get_string_manager()->load_component_strings('mod_redaction', $langue)[$cle])) {
                $manquantes[] = "{$langue}:{$cle}";
            }
        }
    }
    $check('every string of the template and script exists in en and fr (' . implode(',', $manquantes) . ')', !$manquantes);
} finally {
    ai_evaluator::$fournisseurtest = null;
    force_current_language('');
    \core\session\manager::set_user(get_admin());
    if ($course) {
        ob_start();
        delete_course($course, false);
        ob_end_clean();
    }
    foreach ($users as $uid) {
        delete_user($DB->get_record('user', ['id' => $uid]));
        $DB->delete_records('user', ['id' => $uid]);
    }
}

if ($rids) {
    [$insql, $inparams] = $DB->get_in_or_equal($rids);
    $reste = $DB->count_records_select('redaction', "id $insql", $inparams)
        + $DB->count_records_select('redaction_submission', "redactionid $insql", $inparams)
        + $DB->count_records_select('redaction_ai_evaluations', "redactionid $insql", $inparams)
        + $DB->count_records_select('redaction_sujet', "redactionid $insql", $inparams);
    $check("nothing left behind (found {$reste})", $reste === 0);
}

echo $failures ? "\n{$failures} failure(s)\n" : "\nAll checks passed\n";
exit($failures ? 1 : 0);
