<?php
// Pure PHP check of the body sent to Albert: the reasoning of deepseek-v4-flash is switched off (17/11/2026: under load,
// Albert wrote about 12 tokens per second and its reasoning made a correction last more than 5 minutes).
// Usage: php test_albert_body.php

define('MOODLE_INTERNAL', true);

/** @var array Admin settings read by the stand-in for get_config. */
$GLOBALS['reglages'] = [];

/**
 * Stand-in for Moodle's get_config: reads $GLOBALS['reglages'].
 *
 * @param string $plugin
 * @param string $name
 * @return string
 */
function get_config($plugin, $name) {
    return $GLOBALS['reglages'][$name] ?? '';
}

/**
 * Stand-in for Moodle's exception.
 */
class moodle_exception extends \Exception {
    /**
     * @param string $code
     * @param string $module
     * @param string $link
     * @param mixed $a
     */
    public function __construct($code, $module = '', $link = '', $a = null) {
        parent::__construct($code . ' ' . (is_scalar($a) ? $a : ''));
    }
}

require(__DIR__ . '/../../classes/ai_provider/provider_interface.php');
require(__DIR__ . '/../../classes/ai_provider/base_provider.php');
require(__DIR__ . '/../../classes/ai_provider/albert_provider.php');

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

$body = function(string $model): array {
    $provider = new \mod_redaction\ai_provider\albert_provider('cle');
    $method = new \ReflectionMethod($provider, 'build_body');
    return $method->invoke($provider, 'systeme', 'eleve', $model, 2000);
};

test('deepseek-v4-flash: reasoning switched off', fn() => ($body('deepseek-v4-flash')['chat_template_kwargs'] ?? null) === ['thinking' => false]);
test('deepseek-v4-flash: model, messages and max tokens unchanged', function() use ($body) {
    $b = $body('deepseek-v4-flash');
    return $b['model'] === 'deepseek-v4-flash' && $b['max_tokens'] === 2000 && $b['temperature'] === 0.3
        && $b['messages'] === [['role' => 'system', 'content' => 'systeme'], ['role' => 'user', 'content' => 'eleve']];
});
test('gemma: no extra parameter', function() use ($body) {
    $b = $body('gemma-4-31b-it');
    return !array_key_exists('chat_template_kwargs', $b) && !array_key_exists('reasoning_effort', $b) && $b['max_tokens'] === 2000;
});
test('gpt-oss-120b: reduced reasoning, no DeepSeek parameter', function() use ($body) {
    $b = $body('gpt-oss-120b');
    return ($b['reasoning_effort'] ?? null) === 'low' && !array_key_exists('chat_template_kwargs', $b);
});
test('gpt-oss-120b: room left for the reasoning (max tokens raised)', fn() => $body('gpt-oss-120b')['max_tokens'] >= 8000);
test('gpt-oss-120b: a larger budget is kept', function() {
    $provider = new \mod_redaction\ai_provider\albert_provider('cle');
    $method = new \ReflectionMethod($provider, 'build_body');
    return $method->invoke($provider, 's', 'e', 'gpt-oss-120b', 12000)['max_tokens'] === 12000;
});

// The model is an admin setting (30/11/2026, D-142): DeepSeek as long as Albert serves it.
$provider = fn() => new \mod_redaction\ai_provider\albert_provider('cle');
test('no setting: deepseek-v4-flash', function() use ($provider) {
    $GLOBALS['reglages'] = [];
    return \mod_redaction\ai_provider\albert_provider::get_configured_model() === 'deepseek-v4-flash'
        && $provider()->get_default_model() === 'deepseek-v4-flash';
});
test('setting gemma: gemma is used', function() use ($provider) {
    $GLOBALS['reglages'] = ['albert_model' => 'gemma-4-31b-it'];
    return $provider()->get_default_model() === 'gemma-4-31b-it';
});
test('unknown model in the setting: explicit error, no silent fallback', function() {
    $GLOBALS['reglages'] = ['albert_model' => 'albert-large'];
    try {
        \mod_redaction\ai_provider\albert_provider::get_configured_model();
        return false;
    } catch (\moodle_exception $e) {
        return strpos($e->getMessage(), 'ai_albert_unknown_model') === 0;
    }
});
test('models offered: the three chat models served by Albert', fn() =>
    \mod_redaction\ai_provider\albert_provider::MODELS === ['deepseek-v4-flash', 'gemma-4-31b-it', 'gpt-oss-120b']);
$GLOBALS['reglages'] = [];

echo $failures === 0 ? "\nOK\n" : "\n$failures FAIL\n";
exit($failures === 0 ? 0 : 1);
