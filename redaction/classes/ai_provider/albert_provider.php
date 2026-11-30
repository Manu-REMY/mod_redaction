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
 * Albert (Etalab French Government AI) provider for AI evaluation.
 *
 * @package    mod_redaction
 * @copyright  2026 Emmanuel REMY
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_redaction\ai_provider;

defined('MOODLE_INTERNAL') || die();

/**
 * Albert provider implementation.
 * Uses built-in API key (no user configuration needed).
 */
class albert_provider extends base_provider {

    /** @var string API endpoint */
    const ENDPOINT = 'https://albert.api.etalab.gouv.fr/v1/chat/completions';

    /**
     * @var string[] Chat models offered in the admin setting (30/11/2026, D-142): DeepSeek is kept as long as Albert
     * serves it; gemma and gpt-oss are ready for the day its access is restricted to partner administrations.
     */
    const MODELS = ['deepseek-v4-flash', 'gemma-4-31b-it', 'gpt-oss-120b'];

    /** @var string Default model */
    const DEFAULT_MODEL = 'deepseek-v4-flash';

    /**
     * @var string[] Models that reason before they answer: their reasoning is switched off (Emmanuel, 17/11/2026).
     * Under load Albert wrote about 12 tokens per second, and the reasoning made one correction last more than
     * 5 minutes; without it, the same copy took 21 seconds, the content grade unchanged on 6 copies out of 8.
     */
    const MODELES_SANS_RAISONNEMENT = ['deepseek-v4-flash'];

    /**
     * @var string[] Models whose reasoning cannot be switched off: it is reduced, and counts in the tokens of the answer
     * (bench of Sequence Manager, 29/11/2026: gpt-oss-120b with reasoning_effort low, 0.3 to 8 s per call).
     */
    const MODELES_RAISONNEMENT_REDUIT = ['gpt-oss-120b'];

    /** @var int Smallest answer budget of a model that reasons: its reasoning comes before the answer. */
    const JETONS_MIN_RAISONNEMENT = 8000;

    /**
     * Model chosen in the admin settings, DeepSeek when nothing is set.
     *
     * @return string
     * @throws \moodle_exception When the setting names a model the plugin does not offer.
     */
    public static function get_configured_model(): string {
        $model = (string) get_config('mod_redaction', 'albert_model');
        if ($model === '') {
            return self::DEFAULT_MODEL;
        }
        if (!in_array($model, self::MODELS, true)) {
            throw new \moodle_exception('ai_albert_unknown_model', 'redaction', '', $model);
        }
        return $model;
    }

    /**
     * Get the API key for Albert from admin settings.
     *
     * @return string The configured API key, or empty string if not configured.
     */
    public static function get_admin_key(): string {
        $key = get_config('mod_redaction', 'albert_api_key');
        return !empty($key) ? $key : '';
    }

    /**
     * Constructor - uses admin-configured key if none provided.
     *
     * @param string $apikey API key (optional, will use admin key if empty)
     */
    public function __construct(string $apikey = '') {
        if (empty($apikey)) {
            $apikey = self::get_admin_key();
        }
        if (empty($apikey)) {
            throw new \moodle_exception('ai_albert_no_key', 'redaction');
        }
        parent::__construct($apikey);
    }

    /**
     * Get the provider name.
     *
     * @return string
     */
    public function get_name(): string {
        return 'albert';
    }

    /**
     * Get available models.
     *
     * @return array
     */
    public function get_models(): array {
        return self::MODELS;
    }

    /**
     * Get the default model.
     *
     * @return string The model chosen in the admin settings.
     */
    public function get_default_model(): string {
        return self::get_configured_model();
    }

    /**
     * Get the API endpoint.
     *
     * @return string
     */
    protected function get_endpoint(): string {
        return self::ENDPOINT;
    }

    /**
     * Build request headers.
     *
     * @return array
     */
    protected function build_headers(): array {
        return [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apikey,
        ];
    }

    /**
     * Build request body.
     *
     * @param string $systemprompt
     * @param string $userprompt
     * @param string $model
     * @param int $maxtokens
     * @return array
     */
    protected function build_body(string $systemprompt, string $userprompt, string $model, int $maxtokens): array {
        $body = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemprompt],
                ['role' => 'user', 'content' => $userprompt],
            ],
            'max_tokens' => $maxtokens,
            'temperature' => 0.3,
        ];
        if (in_array($model, self::MODELES_SANS_RAISONNEMENT, true)) {
            $body['chat_template_kwargs'] = ['thinking' => false];
        }
        if (in_array($model, self::MODELES_RAISONNEMENT_REDUIT, true)) {
            $body['reasoning_effort'] = 'low';
            $body['max_tokens'] = max($maxtokens, self::JETONS_MIN_RAISONNEMENT);
        }
        return $body;
    }

    /**
     * Parse the API response.
     *
     * @param array $response
     * @return array
     */
    protected function parse_response(array $response): array {
        $content = $response['choices'][0]['message']['content'] ?? '';
        $usage = $response['usage'] ?? [];

        return [
            'content' => $content,
            'prompt_tokens' => $usage['prompt_tokens'] ?? 0,
            'completion_tokens' => $usage['completion_tokens'] ?? 0,
        ];
    }
}
