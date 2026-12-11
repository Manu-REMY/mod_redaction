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
 * Module instance settings form.
 *
 * @package    mod_redaction
 * @copyright  2026 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Module instance settings form.
 */
class mod_redaction_mod_form extends moodleform_mod {

    /**
     * Defines forms elements
     */
    public function definition() {
        global $CFG, $PAGE;

        $mform = $this->_form;

        // Load test API JavaScript module.
        $cmid = $this->_cm ? $this->_cm->id : 0;
        $PAGE->requires->js_call_amd('mod_redaction/test_api', 'init', [$cmid]);

        // Adding the "general" fieldset.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        // Adding the standard "name" field.
        $mform->addElement('text', 'name', get_string('modulename', 'redaction'), ['size' => '64']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        // Adding the standard "intro" and "introformat" fields.
        $this->standard_intro_elements();

        // Autosave interval setting.
        $mform->addElement('header', 'autosavesettings', get_string('autosave_settings', 'redaction'));

        $options = [
            10 => '10 ' . get_string('seconds'),
            30 => '30 ' . get_string('seconds'),
            60 => '60 ' . get_string('seconds'),
            120 => '120 ' . get_string('seconds'),
        ];
        $mform->addElement(
            'select',
            'autosave_interval',
            get_string('autosave_interval', 'redaction'),
            $options
        );
        $mform->setDefault('autosave_interval', 30);
        $mform->addHelpButton('autosave_interval', 'autosave_interval', 'redaction');

        // Submission settings.
        $mform->addElement('header', 'submissionsettings', get_string('submissionsettings', 'redaction'));

        $mform->addElement('selectyesno', 'group_submission', get_string('groupsubmission', 'redaction'));
        $mform->setDefault('group_submission', 1);
        $mform->addHelpButton('group_submission', 'groupsubmission', 'redaction');

        // As in an assignment: the groups that hand in come from this grouping; the grouping of the activity filters.
        $groupements = [0 => get_string('none')];
        foreach (groups_get_all_groupings($this->get_course()->id) as $groupement) {
            $groupements[$groupement->id] = format_string($groupement->name);
        }
        $mform->addElement('select', 'submission_groupingid', get_string('submission_groupingid', 'redaction'), $groupements);
        $mform->setDefault('submission_groupingid', 0);
        $mform->addHelpButton('submission_groupingid', 'submission_groupingid', 'redaction');
        $mform->hideIf('submission_groupingid', 'group_submission', 'eq', 0);

        // Training mode settings.
        $mform->addElement('header', 'training_settings', get_string('training_settings', 'redaction'));
        $mform->setExpanded('training_settings', false);

        $mform->addElement('selectyesno', 'training_enabled', get_string('training_enabled', 'redaction'));
        $mform->setDefault('training_enabled', 0);
        $mform->addHelpButton('training_enabled', 'training_enabled', 'redaction');

        // Maximum training attempts.
        $attemptoptions = [0 => get_string('unlimited', 'redaction')];
        for ($i = 1; $i <= 20; $i++) {
            $attemptoptions[$i] = (string) $i;
        }
        $mform->addElement('select', 'training_max_attempts', get_string('training_max_attempts', 'redaction'), $attemptoptions);
        $mform->setDefault('training_max_attempts', 5);
        $mform->addHelpButton('training_max_attempts', 'training_max_attempts', 'redaction');
        $mform->hideIf('training_max_attempts', 'training_enabled', 'eq', 0);

        // AI Evaluation settings.
        $mform->addElement('header', 'ai_settings', get_string('ai_settings', 'redaction'));
        $mform->setExpanded('ai_settings', false);

        $mform->addElement('selectyesno', 'ai_enabled', get_string('ai_enabled', 'redaction'));
        $mform->setDefault('ai_enabled', 0);
        $mform->addHelpButton('ai_enabled', 'ai_enabled', 'redaction');

        $providers = [
            '' => get_string('ai_provider_select', 'redaction'),
            'albert' => 'Albert (Etalab) - ' . get_string('ai_provider_builtin', 'redaction'),
            'openai' => 'OpenAI (GPT-4)',
            'anthropic' => 'Anthropic (Claude)',
            'mistral' => 'Mistral AI',
        ];
        $mform->addElement('select', 'ai_provider', get_string('ai_provider', 'redaction'), $providers);
        $mform->setDefault('ai_provider', '');
        $mform->addHelpButton('ai_provider', 'ai_provider', 'redaction');
        $mform->hideIf('ai_provider', 'ai_enabled', 'eq', 0);

        // Notice for Albert (built-in key).
        $mform->addElement('static', 'ai_api_key_notice', '', get_string('ai_api_key_builtin_notice', 'redaction'));
        $mform->hideIf('ai_api_key_notice', 'ai_enabled', 'eq', 0);
        $mform->hideIf('ai_api_key_notice', 'ai_provider', 'neq', 'albert');

        // API key field (hidden for providers with built-in keys).
        $mform->addElement('passwordunmask', 'ai_api_key', get_string('ai_api_key', 'redaction'));
        $mform->setType('ai_api_key', PARAM_RAW);
        $mform->addHelpButton('ai_api_key', 'ai_api_key', 'redaction');
        $mform->hideIf('ai_api_key', 'ai_enabled', 'eq', 0);
        $mform->hideIf('ai_api_key', 'ai_provider', 'eq', 'albert');

        // Test API button.
        $mform->addElement(
            'button',
            'test_api_btn',
            get_string('ai_test_connection', 'redaction'),
            ['id' => 'id_test_api_btn']
        );
        $mform->hideIf('test_api_btn', 'ai_enabled', 'eq', 0);

        // Auto-apply AI grades option.
        $mform->addElement('selectyesno', 'ai_auto_apply', get_string('ai_auto_apply', 'redaction'));
        $mform->setDefault('ai_auto_apply', 0);
        $mform->addHelpButton('ai_auto_apply', 'ai_auto_apply', 'redaction');
        $mform->hideIf('ai_auto_apply', 'ai_enabled', 'eq', 0);

        // Assigned subjects mode.
        $mform->addElement('header', 'sujets_settings', get_string('sujets_settings', 'redaction'));
        $mform->setExpanded('sujets_settings', false);

        $mform->addElement('selectyesno', 'sujets_enabled', get_string('sujets_enabled', 'redaction'));
        $mform->setDefault('sujets_enabled', 0);
        $mform->addHelpButton('sujets_enabled', 'sujets_enabled', 'redaction');

        $pergroup = [];
        for ($i = 1; $i <= 8; $i++) {
            $pergroup[$i] = (string) $i;
        }
        $mform->addElement('select', 'sujets_par_groupe', get_string('sujets_par_groupe', 'redaction'), $pergroup);
        $mform->setDefault('sujets_par_groupe', 2);
        $mform->hideIf('sujets_par_groupe', 'sujets_enabled', 'eq', 0);

        $mform->addElement('text', 'sujets_seuil', get_string('sujets_seuil', 'redaction'), ['size' => 5]);
        $mform->setType('sujets_seuil', PARAM_FLOAT);
        $mform->setDefault('sujets_seuil', 16);
        $mform->addHelpButton('sujets_seuil', 'sujets_seuil', 'redaction');
        $mform->hideIf('sujets_seuil', 'sujets_enabled', 'eq', 0);

        // Level the threshold validates, recalled to the student and the teacher (request 15).
        $niveaux = [];
        foreach (\mod_redaction\notes_sujets::NIVEAUX as $code) {
            $niveaux[$code] = get_string('sujets_niveau_' . strtolower($code) . '_label', 'redaction');
        }
        $mform->addElement('select', 'sujets_niveau', get_string('sujets_niveau', 'redaction'), $niveaux);
        $mform->setDefault('sujets_niveau', 'F');
        $mform->addHelpButton('sujets_niveau', 'sujets_niveau', 'redaction');
        $mform->hideIf('sujets_niveau', 'sujets_enabled', 'eq', 0);

        // Request 23: the student reads a success percentage, the teacher and the gradebook keep the grade out of 20.
        $mform->addElement('selectyesno', 'sujets_pourcent', get_string('sujets_pourcent', 'redaction'));
        $mform->setDefault('sujets_pourcent', 0);
        $mform->addHelpButton('sujets_pourcent', 'sujets_pourcent', 'redaction');
        $mform->hideIf('sujets_pourcent', 'sujets_enabled', 'eq', 0);

        // Language mastery: only the assigned subjects mode assesses it for now.
        $mform->addElement('selectyesno', 'langue_enabled', get_string('langue_enabled', 'redaction'));
        $mform->setDefault('langue_enabled', 1);
        $mform->addHelpButton('langue_enabled', 'langue_enabled', 'redaction');
        $mform->hideIf('langue_enabled', 'sujets_enabled', 'eq', 0);

        $mform->addElement('text', 'langue_points', get_string('langue_points', 'redaction'), ['size' => 5]);
        $mform->setType('langue_points', PARAM_FLOAT);
        $mform->setDefault('langue_points', 2);
        $mform->addHelpButton('langue_points', 'langue_points', 'redaction');
        $mform->hideIf('langue_points', 'sujets_enabled', 'eq', 0);
        $mform->hideIf('langue_points', 'langue_enabled', 'eq', 0);

        // Request 3: the language may cap the grade, off by default, set activity by activity.
        $exigences = [];
        foreach (\mod_redaction\langue::EXIGENCES as $valeur => $nom) {
            $exigences[$valeur] = get_string('langue_exigence_' . $nom, 'redaction');
        }
        $mform->addElement('select', 'langue_exigence', get_string('langue_exigence', 'redaction'), $exigences);
        $mform->setDefault('langue_exigence', \mod_redaction\langue::EXIGENCE_AUCUNE);
        $mform->addHelpButton('langue_exigence', 'langue_exigence', 'redaction');
        $mform->hideIf('langue_exigence', 'sujets_enabled', 'eq', 0);
        $mform->hideIf('langue_exigence', 'langue_enabled', 'eq', 0);

        $mform->addElement('text', 'langue_plafond', get_string('langue_plafond', 'redaction'), ['size' => 5]);
        $mform->setType('langue_plafond', PARAM_FLOAT);
        $mform->setDefault('langue_plafond', 9.5);
        $mform->addHelpButton('langue_plafond', 'langue_plafond', 'redaction');
        $mform->hideIf('langue_plafond', 'sujets_enabled', 'eq', 0);
        $mform->hideIf('langue_plafond', 'langue_enabled', 'eq', 0);
        $mform->hideIf('langue_plafond', 'langue_exigence', 'eq', \mod_redaction\langue::EXIGENCE_AUCUNE);

        // Sentences expected in each answer: a warning before the submission, never a grade.
        $phrases = [0 => get_string('sujets_phrases_aucune', 'redaction')];
        for ($i = 1; $i <= 5; $i++) {
            $phrases[$i] = (string) $i;
        }
        $mform->addElement('select', 'sujets_phrases', get_string('sujets_phrases', 'redaction'), $phrases);
        $mform->setDefault('sujets_phrases', 2);
        $mform->addHelpButton('sujets_phrases', 'sujets_phrases', 'redaction');
        $mform->hideIf('sujets_phrases', 'sujets_enabled', 'eq', 0);

        // Add standard grading elements.
        $this->standard_grading_coursemodule_elements();

        // Add standard elements.
        $this->standard_coursemodule_elements();

        // Add standard buttons.
        $this->add_action_buttons();
    }

    /**
     * Enforce validation rules.
     *
     * @param array $data array of ("fieldname"=>value) of submitted data
     * @param array $files array of uploaded files "element_name"=>tmp_file_path
     * @return array of "element_name"=>"error_description" if there are errors
     */
    public function validation($data, $files) {
        global $CFG;

        $errors = parent::validation($data, $files);

        // Validate AI settings.
        if (!empty($data['ai_enabled'])) {
            if (empty($data['ai_provider'])) {
                $errors['ai_provider'] = get_string('ai_provider_required', 'redaction');
            }
            // API key is only required for providers without built-in keys.
            if (empty($data['ai_api_key']) && !empty($data['ai_provider'])) {
                require_once($CFG->dirroot . '/mod/redaction/classes/ai_config.php');
                if (\mod_redaction\ai_config::requires_user_api_key($data['ai_provider'])) {
                    $errors['ai_api_key'] = get_string('ai_api_key_required', 'redaction');
                }
            }
        }

        // Training mode requires AI to be enabled.
        if (!empty($data['training_enabled']) && empty($data['ai_enabled'])) {
            $errors['training_enabled'] = get_string('training_requires_ai', 'redaction');
        }

        // Assigned subjects mode relies on the AI evaluation and a sensible threshold.
        if (!empty($data['sujets_enabled'])) {
            if (empty($data['ai_enabled'])) {
                $errors['sujets_enabled'] = get_string('sujets_requires_ai', 'redaction');
            }
            if (!in_array($data['sujets_niveau'] ?? 'F', \mod_redaction\notes_sujets::NIVEAUX, true)) {
                $errors['sujets_niveau'] = get_string('sujets_niveau_invalid', 'redaction');
            }
            if (!isset($data['sujets_seuil']) || $data['sujets_seuil'] < 0 || $data['sujets_seuil'] > 20) {
                $errors['sujets_seuil'] = get_string('sujets_seuil_invalid', 'redaction');
            }
            // At least the 2 points of the note de service; 10 leaves half of the grade to the content.
            if (!empty($data['langue_enabled']) && (!isset($data['langue_points']) || $data['langue_points'] < 2
                    || $data['langue_points'] > 10)) {
                $errors['langue_points'] = get_string('langue_points_invalid', 'redaction');
            }
            if (!empty($data['langue_enabled'])) {
                $exigence = (int) ($data['langue_exigence'] ?? \mod_redaction\langue::EXIGENCE_AUCUNE);
                if (!array_key_exists($exigence, \mod_redaction\langue::EXIGENCES)) {
                    $errors['langue_exigence'] = get_string('langue_exigence_invalid', 'redaction');
                } else if ($exigence !== \mod_redaction\langue::EXIGENCE_AUCUNE
                        && (!isset($data['langue_plafond']) || $data['langue_plafond'] < 0 || $data['langue_plafond'] > 20)) {
                    $errors['langue_plafond'] = get_string('langue_plafond_invalid', 'redaction');
                }
            }
        }

        return $errors;
    }
}
