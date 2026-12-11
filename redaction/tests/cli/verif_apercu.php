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
 * CLI check of the preview of the student screen for the teacher (request 24, no PHPUnit needed).
 *
 * Usage: php verif_apercu.php
 * It creates a throw-away course, activities, a group and users, then removes them. The provider is
 * simulated and the activities use a provider name no real API answers to: no AI call can happen.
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

\core\session\manager::set_user(get_admin());
force_current_language('fr');

$now = time();
$sim = new fournisseur_simule();
ai_evaluator::$fournisseurtest = $sim;
$course = null;
$users = [];
$studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$teacherrole = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
$moduleid = (int) $DB->get_field('modules', 'id', ['name' => 'redaction'], MUST_EXIST);
$rids = [];

try {
    $course = create_course((object) [
        'fullname' => 'verif_apercu temporaire',
        'shortname' => 'verif_apercu_' . $now,
        'category' => core_course_category::get_default()->id,
    ]);
    foreach (['P' => $teacherrole, 'A' => $studentrole] as $lettre => $role) {
        $uid = user_create_user((object) [
            'username' => 'verifapr' . strtolower($lettre) . $now, 'firstname' => 'Compte' . $lettre, 'lastname' => 'Test' . $lettre,
            'email' => "verifapr{$lettre}{$now}@example.invalid", 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
        ], false, false);
        $users[$lettre] = $uid;
        enrol_try_internal_enrol($course->id, $uid, $role);
    }
    [$prof, $a] = array_values($users);
    $g1 = (int) groups_create_group((object) ['courseid' => $course->id, 'name' => '9Z-GRP01']);
    groups_add_member($g1, $a);

    // One activity handed in by groups, one by each student; both with a deadline long passed.
    $creer = function (int $groupe) use ($course, $moduleid, $now, $DB, &$rids) {
        $id = redaction_add_instance((object) [
            'course' => $course->id, 'name' => 'verif_apercu temporaire', 'intro' => '', 'introformat' => FORMAT_HTML,
            'ai_enabled' => 1, 'ai_provider' => 'simule', 'training_enabled' => 1, 'ai_auto_apply' => 1, 'group_submission' => $groupe,
            'training_max_attempts' => 5, 'sujets_enabled' => 1, 'sujets_par_groupe' => 2, 'sujets_seuil' => 12, 'langue_enabled' => 0,
        ]);
        $rids[] = $id;
        $cmid = add_course_module((object) [
            'course' => $course->id, 'module' => $moduleid, 'instance' => $id, 'section' => 0, 'groupmode' => SEPARATEGROUPS,
        ]);
        course_add_cm_to_section($course->id, $cmid, 0);
        $ids = [];
        for ($i = 1; $i <= 3; $i++) {
            $ids[$i] = (int) $DB->insert_record('redaction_sujet', (object) [
                'redactionid' => $id, 'sortorder' => $i, 'titre' => 'Systeme' . $i, 'contenu' => '<p>Enonce' . $i . '</p>',
                'contenuformat' => FORMAT_HTML, 'corrige' => 'E1 : le gouvernail pivote. E2 : la barre.', 'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
        $DB->set_field('redaction_correction', 'deadline_date', $now - 3600, ['redactionid' => $id]);
        return [$DB->get_record('redaction', ['id' => $id], '*', MUST_EXIST), get_coursemodule_from_id('redaction', $cmid, 0, false, MUST_EXIST), $ids];
    };

    foreach ([1 => 'group', 0 => 'individual'] as $groupe => $nom) {
        [$redaction, $cm, $ids] = $creer($groupe);
        $cmid = (int) $cm->id;
        $context = context_module::instance($cmid);
        $check("{$nom}: the activity can be previewed", \mod_redaction\sujets::apercu_possible((int) $redaction->id));
        $check("{$nom}: the deadline is passed for a student", redaction_deadline_passed($redaction, (object) ['userid' => $a, 'groupid' => $g1]));

        // The teacher, in no group, writes on the first two subjects.
        $r = appeler($prof, fn() => \mod_redaction\external\save_sujet_reponse::execute($cmid, $ids[1], 'Le gouvernail pivote et le bateau tourne.'));
        $check("{$nom}: the teacher saves an answer, deadline passed, no group ({$nom})", is_array($r) && !empty($r['success']));
        $r = appeler($prof, fn() => \mod_redaction\external\save_sujet_reponse::execute($cmid, $ids[2], 'La barre commande le gouvernail.'));
        $check("{$nom}: second subject saved", is_array($r) && !empty($r['success']));
        $r = appeler($prof, fn() => \mod_redaction\external\save_sujet_reponse::execute($cmid, $ids[3], 'x'));
        $check("{$nom}: a subject outside the preview is refused", !is_array($r) || empty($r['success']));

        $copies = $DB->get_records('redaction_submission', ['redactionid' => $redaction->id]);
        $apercu = reset($copies);
        $check("{$nom}: one copy, flagged as a preview, of the teacher, with no group", count($copies) === 1 && (int) $apercu->apercu === 1
            && (int) $apercu->userid === $prof && (int) $apercu->groupid === 0);
        $check("{$nom}: no subject drawn nor stored for the preview", !$DB->record_exists('redaction_sujet_eleve', ['redactionid' => $redaction->id])
            && !$DB->record_exists('redaction_sujet_groupe', ['redactionid' => $redaction->id]));

        // A feedback, then the final version.
        $r = appeler($prof, fn() => \mod_redaction\external\submit_sujets::execute($cmid));
        $check("{$nom}: the teacher asks for a feedback", is_array($r) && !empty($r['success']) && !empty($r['evaluationid']));
        retirer_taches((int) $apercu->id);
        $sim->reponses = [ia(15, 'Bien vu.'), ia(17, 'Juste.')];
        ai_evaluator::process_evaluation((int) $r['evaluationid']);
        $rendre = function () use ($redaction, $cm, $context, $prof, $DB, $PAGE) {
            \core\session\manager::set_user(core_user::get_user($prof));
            $PAGE->set_url('/mod/redaction/view.php', ['id' => $cm->id, 'page' => 'apercu']);
            $PAGE->set_context($context);
            $output = $PAGE->get_renderer('core');
            $copie = redaction_get_or_create_apercu($redaction, $prof);
            $data = (new \mod_redaction\output\sujets_eleve($redaction, $cm, $context, $copie, 0))->export_for_template($output);
            return [$data, $output->render_from_template('mod_redaction/sujets_eleve', $data)];
        };
        [$d, $h] = $rendre();
        $check("{$nom}: the feedback shows on the preview screen, threshold reached", $d['hasindicatif'] && $d['atteint'] && !$d['hasnote']
            && strpos($h, 'Bien vu.') !== false && count($d['items']) === 2 && !$d['tard']);

        $r = appeler($prof, fn() => \mod_redaction\external\submit_final::execute($cmid));
        $check("{$nom}: the teacher hands in the final version", is_array($r) && !empty($r['success']) && !empty($r['evaluationid']));
        retirer_taches((int) $apercu->id);
        $sim->reponses = [ia(15, 'Bien vu.'), ia(17, 'Juste.')];
        oublier_fond((int) $r['evaluationid']);
        ai_evaluator::process_evaluation((int) $r['evaluationid']);
        [$d, $h] = $rendre();
        $check("{$nom}: the final grade shows on the preview screen", $d['hasnote'] && $d['valide'] && $d['rendue']);

        // Nothing reaches the grades, the gradebook or the list of the copies.
        $notes = redaction_get_user_grades_sujets($redaction);
        $check("{$nom}: no grade for the teacher, none invented for the student", !array_key_exists($prof, $notes)
            && ($notes[$a]->rawgrade ?? null) === null);
        redaction_update_grades($redaction);
        $carnet = grade_get_grades($course->id, 'mod', 'redaction', $redaction->id, [$prof]);
        $ligne = $carnet->items[0]->grades[$prof] ?? null;
        $check("{$nom}: nothing in the gradebook for the teacher", $ligne === null || $ligne->grade === null);
        \core\session\manager::set_user(core_user::get_user($prof));
        $liste = json_encode((new \mod_redaction\output\grading_sujets($redaction, $cm, $context))->export_for_template($PAGE->get_renderer('core')));
        $check("{$nom}: the list of the copies shows no feedback of the preview", strpos($liste, 'Bien vu.') === false);

        // The student is not disturbed: own copy, own deadline.
        $copieeleve = redaction_get_or_create_submission($redaction, $groupe ? $g1 : 0, $a);
        $check("{$nom}: the student has another copy, not a preview", (int) $copieeleve->id !== (int) $apercu->id && (int) $copieeleve->apercu === 0);
        // One of the student's own subjects: in an individual activity they are drawn among the three.
        $sien = (int) array_key_first(\mod_redaction\sujets::de_soumission($redaction, $copieeleve));
        $r = appeler($a, fn() => \mod_redaction\external\save_sujet_reponse::execute($cmid, $sien, 'x'));
        $check("{$nom}: the deadline still stops the student (" . (is_array($r) ? json_encode($r) : get_class($r) . ' ' . $r->getMessage()) . ')',
            is_array($r) && empty($r['success']));

        // Start again: everything of the preview goes, nothing of the student.
        $check("{$nom}: start again deletes the preview", redaction_delete_apercu($redaction, $prof)
            && !$DB->record_exists('redaction_submission', ['id' => $apercu->id])
            && !$DB->record_exists('redaction_ai_evaluations', ['submissionid' => $apercu->id])
            && !$DB->record_exists('redaction_sujet_reponse', ['submissionid' => $apercu->id])
            && $DB->record_exists('redaction_submission', ['id' => $copieeleve->id]));
        $check("{$nom}: nothing to delete the second time", redaction_delete_apercu($redaction, $prof) === false);
    }

    foreach (['apercu', 'apercu_bandeau', 'apercu_recommencer', 'apercu_impossible'] as $cle) {
        foreach (['en', 'fr'] as $langue) {
            $check("string {$cle} exists in {$langue}", get_string_manager()->string_exists($cle, 'mod_redaction')
                && get_string_manager()->get_string($cle, 'mod_redaction', null, $langue) !== '');
        }
    }
} catch (\Throwable $e) {
    $check('no exception: ' . get_class($e) . ' ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', false);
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
