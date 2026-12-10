<?php
// Pure PHP check (no Moodle needed): the subjects assigned to groups are user data (request 20, D-143).
// Duplicating an activity (a backup without user data) must not copy them: the copy starts with no group assigned
// and no deadline.
// Usage: php test_sauvegarde_attributions.php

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

/**
 * The code inside the first "if ($userinfo) { ... }" block of a file.
 */
function bloc_userinfo(string $code): string {
    $debut = strpos($code, 'if ($userinfo) {');
    if ($debut === false) {
        return '';
    }
    $profondeur = 0;
    for ($i = $debut; $i < strlen($code); $i++) {
        if ($code[$i] === '{') {
            $profondeur++;
        } else if ($code[$i] === '}') {
            $profondeur--;
            if ($profondeur === 0) {
                return substr($code, $debut, $i - $debut + 1);
            }
        }
    }
    return '';
}

$dir = __DIR__ . '/../../backup/moodle2';
$backup = file_get_contents($dir . '/backup_redaction_stepslib.php');
$restore = file_get_contents($dir . '/restore_redaction_stepslib.php');

test('backup: redaction_sujet_groupe is read only with user data', function() use ($backup) {
    return substr_count($backup, "set_source_table('redaction_sujet_groupe'") === 1
        && strpos(bloc_userinfo($backup), "set_source_table('redaction_sujet_groupe'") !== false;
});

test('restore: sujet_groupe is restored only with user data', function() use ($restore) {
    return substr_count($restore, "restore_path_element('redaction_sujet_groupe'") === 1
        && strpos(bloc_userinfo($restore), "restore_path_element('redaction_sujet_groupe'") !== false;
});

// 10/12/2026, Emmanuel: a copy starts with no deadline; the deadlines of the groups would submit it automatically too soon.
test('backup: redaction_overrides (deadlines of groups and students) is read only with user data', function() use ($backup) {
    return substr_count($backup, "set_source_table('redaction_overrides'") === 1
        && strpos(bloc_userinfo($backup), "set_source_table('redaction_overrides'") !== false;
});

test('restore: overrides are restored only with user data', function() use ($restore) {
    return substr_count($restore, "restore_path_element('redaction_override'") === 1
        && strpos(bloc_userinfo($restore), "restore_path_element('redaction_override'") !== false;
});

test('backup: the subjects themselves stay outside user data', function() use ($backup) {
    return strpos($backup, "set_source_table('redaction_sujet',") !== false
        && strpos(bloc_userinfo($backup), "set_source_table('redaction_sujet',") === false;
});

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
