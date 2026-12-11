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
 * Preview of the student screen of the assigned subjects mode, for the teacher (request 24).
 *
 * The teacher works on a copy of their own: real feedback of the AI, but no grade in the gradebook, no line in the
 * list of the copies and no deadline. "Start again" deletes it.
 *
 * @package    mod_redaction
 * @copyright  2026 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$apercuurl = new moodle_url('/mod/redaction/view.php', ['id' => $cm->id, 'page' => 'apercu']);
$PAGE->set_url($apercuurl);
$PAGE->set_title(format_string($redaction->name) . ' - ' . get_string('apercu', 'redaction'));

if (!\mod_redaction\sujets::apercu_possible((int) $redaction->id)) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('apercu_impossible', 'redaction'), 'warning');
    echo $OUTPUT->footer();
    exit;
}

if (optional_param('recommencer', 0, PARAM_BOOL)) {
    require_sesskey();
    redaction_delete_apercu($redaction, (int) $USER->id);
    redirect($apercuurl);
}

$submission = redaction_get_or_create_apercu($redaction, (int) $USER->id);

$PAGE->requires->js_call_amd('mod_redaction/sujets', 'init', [[
    'cmid' => (int) $cm->id,
    'submissionid' => (int) $submission->id,
    'phrases' => (int) ($redaction->sujets_phrases ?? 0),
]]);

$screen = new \mod_redaction\output\sujets_eleve($redaction, $cm, $context, $submission, 0);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('apercu', 'redaction'));
echo $OUTPUT->notification(get_string('apercu_bandeau', 'redaction'), 'info', false);
echo $OUTPUT->single_button(new moodle_url($apercuurl, ['recommencer' => 1]), get_string('apercu_recommencer', 'redaction'), 'post');
echo $OUTPUT->render_from_template('mod_redaction/sujets_eleve', $screen->export_for_template($OUTPUT));
echo $OUTPUT->footer();
