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

namespace mod_redaction\output;

defined('MOODLE_INTERNAL') || die();

use mod_redaction\langue;

/**
 * Context of the template langue_bloc: the language assessment of one correction, for the student or the teacher.
 *
 * @package    mod_redaction
 * @copyright  2026 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class langue_bloc {

    /**
     * Context of the template, from the assessment stored on an evaluation.
     *
     * Every value comes from the student's text or from the plugin: quotes are escaped by the template.
     *
     * @param string|null $languejson The langue_json field of an evaluation.
     * @param bool $pourenseignant Whether to show how many quotes of the AI were dropped.
     * @param bool $pourcent Request 23, for the student: success percentages instead of points.
     * @return array|null Null when the correction did not assess the language.
     */
    public static function donnees(?string $languejson, bool $pourenseignant, bool $pourcent = false): ?array {
        $langue = json_decode((string) $languejson, true);
        if (!is_array($langue) || !is_array($langue['paliers'] ?? null)) {
            return null;
        }

        $paliers = [];
        foreach (langue::DIMENSIONS as $dimension) {
            $sigle = (string) ($langue['paliers'][$dimension] ?? '');
            if (!array_key_exists($sigle, langue::PALIERS)) {
                return null;
            }
            $paliers[] = [
                'dimension' => get_string('langue_dim_' . $dimension, 'mod_redaction'),
                'mot' => get_string('langue_palier_' . strtolower($sigle), 'mod_redaction'),
                'sigle' => $sigle,
                'bas' => in_array($sigle, ['TI', 'I'], true),
            ];
        }

        $fautes = [];
        // Request 16: the mistakes of one kind together, each with its rule.
        $liste = (array) ($langue['fautes'] ?? []);
        usort($liste, fn($x, $y) => strcmp((string) ($x['type'] ?? ''), (string) ($y['type'] ?? '')));
        foreach ($liste as $faute) {
            $fois = (int) ($faute['fois'] ?? 1);
            $fautes[] = [
                'cite' => get_string('langue_citation', 'mod_redaction', (string) ($faute['cite'] ?? '')),
                'correction' => (string) ($faute['correction'] ?? ''),
                'hastype' => !empty($faute['type']),
                'type' => !empty($faute['type']) ? get_string('langue_type_' . $faute['type'], 'mod_redaction') : '',
                'hasfois' => $fois > 1,
                'fois' => get_string('langue_fois', 'mod_redaction', $fois),
                'hasregle' => trim((string) ($faute['regle'] ?? '')) !== '',
                'regle' => trim((string) ($faute['regle'] ?? '')),
            ];
        }

        $remarques = [];
        foreach ((array) ($langue['remarques'] ?? []) as $remarque) {
            $remarques[] = [
                'cite' => get_string('langue_citation', 'mod_redaction', (string) ($remarque['cite'] ?? '')),
                'hastype' => !empty($remarque['type']),
                'type' => !empty($remarque['type']) ? get_string('langue_type_' . $remarque['type'], 'mod_redaction') : '',
                'hasregle' => trim((string) ($remarque['regle'] ?? '')) !== '',
                'regle' => trim((string) ($remarque['regle'] ?? '')),
            ];
        }

        // 17/11/2026: for the student, what to do on each dimension under TS. It does not rely on the AI, whose advice
        // can be missing or removed by the filter of the words of the answer key.
        $progresser = [];
        if (!$pourenseignant) {
            foreach (langue::DIMENSIONS as $dimension) {
                if (($langue['paliers'][$dimension] ?? '') !== 'TS') {
                    $progresser[] = [
                        'dimension' => get_string('langue_dim_' . $dimension, 'mod_redaction'),
                        'conseil' => get_string('langue_progresser_' . $dimension, 'mod_redaction'),
                    ];
                }
            }
        }

        // Request 3: the cap and its reason, for the teacher with the computed grade, for the student with what to do.
        $plafond = '';
        if (is_array($langue['plafond'] ?? null)) {
            $noms = array_map(fn($dimension) => \core_text::strtolower(get_string('langue_dim_' . $dimension, 'mod_redaction')),
                array_intersect(langue::DIMENSIONS, (array) ($langue['plafond']['defaillantes'] ?? [])));
            $exigence = langue::EXIGENCES[(int) ($langue['plafond']['exigence'] ?? 0)] ?? 'aucune';
            $chaine = $pourenseignant ? 'langue_plafond_enseignant' : ($pourcent ? 'langue_plafond_eleve_pc' : 'langue_plafond_eleve');
            $plafond = get_string($chaine, 'mod_redaction', (object) [
                'plafond' => $pourcent ? \mod_redaction\notes_sujets::pourcent((float) $langue['plafond']['note'])
                    : format_float((float) $langue['plafond']['note'], 1, true, true),
                'avant' => format_float((float) ($langue['plafond']['avant'] ?? 0), 1, true, true),
                'liste' => implode(', ', $noms),
                'exigence' => get_string('langue_exigence_nom_' . $exigence, 'mod_redaction'),
            ]);
        }

        $ecartees = (int) ($langue['ecartees'] ?? 0);
        $sur = (float) ($langue['sur'] ?? 0);
        if (!$pourcent) {
            $titre = get_string('langue_titre', 'mod_redaction', (object) [
                'points' => format_float((float) ($langue['points'] ?? 0), 1, true, true),
                'sur' => format_float($sur, 1, true, true),
            ]);
        } else if ($sur > 0) {
            $titre = get_string('langue_titre_pc', 'mod_redaction', \mod_redaction\notes_sujets::pourcent((float) ($langue['points'] ?? 0), $sur));
        } else {
            // No scale kept with this correction: the title alone, never a made-up percentage.
            $titre = get_string('langue_titre_seul', 'mod_redaction');
        }
        return [
            'hasplafond' => $plafond !== '',
            'plafond' => $plafond,
            'titre' => $titre,
            'paliers' => $paliers,
            'hasfautes' => !empty($fautes),
            'fautes' => $fautes,
            'hasremarques' => !empty($remarques),
            'remarques' => $remarques,
            'hasprogresser' => !empty($progresser),
            'progresser' => $progresser,
            'hasconseil' => trim((string) ($langue['conseil'] ?? '')) !== '',
            'conseil' => trim((string) ($langue['conseil'] ?? '')),
            'hasecartees' => $pourenseignant && $ecartees > 0,
            'ecartees' => $pourenseignant && $ecartees > 0 ? get_string('langue_ecartees', 'mod_redaction', $ecartees) : '',
        ];
    }
}
