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
 * Backup steps for mod_redaction.
 *
 * @package    mod_redaction
 * @copyright  2025 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Define the complete redaction structure for backup.
 *
 * @package    mod_redaction
 * @copyright  2025 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_redaction_activity_structure_step extends backup_activity_structure_step {

    /**
     * Define the structure of the backup file.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        // To know if we are including userinfo.
        $userinfo = $this->get_setting_value('userinfo');

        // Define each element separated.
        $redaction = new backup_nested_element('redaction', ['id'], [
            'name',
            'intro',
            'introformat',
            'group_submission',
            'submission_groupingid',
            'autosave_interval',
            'ai_enabled',
            'ai_provider',
            'ai_api_key',
            'ai_auto_apply',
            'training_enabled',
            'training_max_attempts',
            'sujets_enabled',
            'sujets_par_groupe',
            'sujets_seuil',
            'langue_enabled',
            'langue_points',
            'langue_exigence',
            'langue_plafond',
            'sujets_phrases',
            'sujets_niveau',
            'sujets_pourcent',
            'sujets_theme',
            'sujets_aide_partiel',
            'sujets_aide_rien',
            'timecreated',
            'timemodified',
        ]);

        $consignes = new backup_nested_element('consignes', ['id'], [
            'titre',
            'consignes',
            'consignesformat',
            'criteres',
            'criteresformat',
            'documents',
            'documentsformat',
            'locked',
            'timecreated',
            'timemodified',
        ]);

        $correction = new backup_nested_element('correction', ['id'], [
            'modele_reponse',
            'modele_reponseformat',
            'grille_criteres',
            'ai_instructions',
            'submission_date',
            'deadline_date',
            'timecreated',
            'timemodified',
        ]);

        $submissions = new backup_nested_element('submissions');
        $submission = new backup_nested_element('submission', ['id'], [
            'groupid',
            'userid',
            'titre',
            'contenu',
            'contenuformat',
            'status',
            'grade',
            'grade_enseignant',
            'grade_enseignant_time',
            'feedback',
            'feedbackformat',
            'training_count',
            'apercu',
            'timesubmitted',
            'timecreated',
            'timemodified',
        ]);

        $histories = new backup_nested_element('histories');
        $history = new backup_nested_element('history', ['id'], [
            'groupid',
            'userid',
            'titre',
            'contenu',
            'contenuformat',
            'version_number',
            'word_count',
            'char_count',
            'saved_by',
            'timecreated',
        ]);

        $aievaluations = new backup_nested_element('ai_evaluations');
        $aievaluation = new backup_nested_element('ai_evaluation', ['id'], [
            'groupid',
            'userid',
            'provider',
            'model',
            'prompt_tokens',
            'completion_tokens',
            'raw_response',
            'parsed_grade',
            'parsed_feedback',
            'criteria_json',
            'sujets_json',
            'langue_json',
            'langue_points',
            'finale',
            'empreinte',
            'status',
            'error_message',
            'applied_by',
            'applied_at',
            'timecreated',
            'timemodified',
        ]);

        $overrides = new backup_nested_element('overrides');
        $override = new backup_nested_element('override', ['id'], [
            'groupid',
            'userid',
            'deadline_date',
            'sortorder',
            'timecreated',
            'timemodified',
        ]);

        $sujets = new backup_nested_element('sujets');
        $sujet = new backup_nested_element('sujet', ['id'], [
            'sortorder',
            'titre',
            'contenu',
            'contenuformat',
            'corrige',
            'lexique',
            'timecreated',
            'timemodified',
        ]);

        $sujetgroupes = new backup_nested_element('sujet_groupes');
        $sujetgroupe = new backup_nested_element('sujet_groupe', ['id'], [
            'groupid',
            'sujetid',
            'rang',
            'timecreated',
        ]);

        $sujeteleves = new backup_nested_element('sujet_eleves');
        $sujeteleve = new backup_nested_element('sujet_eleve', ['id'], [
            'userid',
            'sujetid',
            'rang',
            'timecreated',
        ]);

        $sujetreponses = new backup_nested_element('sujet_reponses');
        $sujetreponse = new backup_nested_element('sujet_reponse', ['id'], [
            'sujetid',
            'contenu',
            'contenuformat',
            'userid',
            'timemodified',
        ]);

        $sujetmembres = new backup_nested_element('sujet_membres');
        $sujetmembre = new backup_nested_element('sujet_membre', ['id'], [
            'userid',
        ]);

        // Build the tree.
        $redaction->add_child($consignes);
        $redaction->add_child($correction);
        // The subjects come before the submissions: the restore of an answer maps its subject.
        $redaction->add_child($sujets);
        $sujets->add_child($sujet);
        $redaction->add_child($sujetgroupes);
        $sujetgroupes->add_child($sujetgroupe);
        $redaction->add_child($sujeteleves);
        $sujeteleves->add_child($sujeteleve);
        $redaction->add_child($submissions);
        $redaction->add_child($overrides);
        $overrides->add_child($override);
        $submissions->add_child($submission);
        $submission->add_child($histories);
        $histories->add_child($history);
        $submission->add_child($aievaluations);
        $aievaluations->add_child($aievaluation);
        $submission->add_child($sujetreponses);
        $sujetreponses->add_child($sujetreponse);
        $aievaluation->add_child($sujetmembres);
        $sujetmembres->add_child($sujetmembre);

        // Define sources.
        $redaction->set_source_table('redaction', ['id' => backup::VAR_ACTIVITYID]);
        $consignes->set_source_table('redaction_consignes', ['redactionid' => backup::VAR_PARENTID]);
        $correction->set_source_table('redaction_correction', ['redactionid' => backup::VAR_PARENTID]);
        $sujet->set_source_table('redaction_sujet', ['redactionid' => backup::VAR_PARENTID]);

        // Only include user data if requested.
        if ($userinfo) {
            $submission->set_source_table('redaction_submission', ['redactionid' => backup::VAR_PARENTID]);
            $history->set_source_table('redaction_history', ['submissionid' => backup::VAR_PARENTID]);
            $aievaluation->set_source_table('redaction_ai_evaluations', ['submissionid' => backup::VAR_PARENTID]);
            $sujetreponse->set_source_table('redaction_sujet_reponse', ['submissionid' => backup::VAR_PARENTID]);
            $sujetmembre->set_source_table('redaction_sujet_membre', ['evaluationid' => backup::VAR_PARENTID]);
            // The deadlines of groups and students are user data: a duplicated activity starts with none (10/12/2026).
            $override->set_source_table('redaction_overrides', ['redactionid' => backup::VAR_PARENTID]);
            // The subjects assigned to the groups are user data: a duplicated activity starts with none (request 20).
            $sujetgroupe->set_source_table('redaction_sujet_groupe', ['redactionid' => backup::VAR_PARENTID]);
            // The subjects drawn for each student are user data.
            $sujeteleve->set_source_table('redaction_sujet_eleve', ['redactionid' => backup::VAR_PARENTID]);
        }

        // Define ID annotations.
        $redaction->annotate_ids('grouping', 'submission_groupingid');
        $submission->annotate_ids('user', 'userid');
        $sujeteleve->annotate_ids('user', 'userid');
        $submission->annotate_ids('group', 'groupid');
        $history->annotate_ids('user', 'userid');
        $history->annotate_ids('user', 'saved_by');
        $history->annotate_ids('group', 'groupid');
        $aievaluation->annotate_ids('user', 'userid');
        $aievaluation->annotate_ids('user', 'applied_by');
        $aievaluation->annotate_ids('group', 'groupid');
        $sujetgroupe->annotate_ids('group', 'groupid');
        $sujetreponse->annotate_ids('user', 'userid');
        $sujetmembre->annotate_ids('user', 'userid');
        $override->annotate_ids('user', 'userid');
        $override->annotate_ids('group', 'groupid');

        // Define file annotations.
        $redaction->annotate_files('mod_redaction', 'intro', null);

        // Return the root element (redaction), wrapped into standard activity structure.
        return $this->prepare_activity_structure($redaction);
    }
}
