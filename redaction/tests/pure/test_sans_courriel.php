<?php
// Pure PHP check (no Moodle needed): mod_redaction sends no message at all (D-199, 10/12/2026).
// No message provider, no message_send(), no observer that notifies, no orphan notification strings.
// Usage: php test_sans_courriel.php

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

$root = realpath(__DIR__ . '/../..');

test('db/messages.php declares no message provider (file removed)', function() use ($root) {
    return !file_exists($root . '/db/messages.php');
});

test('classes/notification_manager.php is removed', function() use ($root) {
    return !file_exists($root . '/classes/notification_manager.php');
});

test('db/events.php has no notification observer', function() use ($root) {
    return strpos(file_get_contents($root . '/db/events.php'), 'notification_manager') === false;
});

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$senders = [];
foreach ($it as $file) {
    $path = $file->getPathname();
    if (substr($path, -4) !== '.php' || strpos($path, '/tests/') !== false || strpos($path, '/.git/') !== false) {
        continue;
    }
    if (preg_match('/\bmessage_send\s*\(|new\s+\\\\core\\\\message\\\\message\b/', file_get_contents($path))) {
        $senders[] = substr($path, strlen($root) + 1);
    }
}
test('no code calls message_send() or builds a core\\message\\message (' . implode(', ', $senders) . ')',
    function() use ($senders) {
        return $senders === [];
    });

foreach (['en', 'fr'] as $lang) {
    $strings = file_get_contents($root . '/lang/' . $lang . '/redaction.php');
    test("lang/$lang has no messageprovider: or notification_ strings", function() use ($strings) {
        return !preg_match("/\\\$string\['(messageprovider:|notification_)/", $strings);
    });
}

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
