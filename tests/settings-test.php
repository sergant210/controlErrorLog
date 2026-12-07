<?php

/**
 * Standalone regression test for transport/code default consistency (#61).
 *
 * Run: php tests/settings-test.php
 */
require_once __DIR__ . '/checker.php';

$check = celTestMakeChecker($failures);

$root = dirname(__DIR__);
$transport = file_get_contents($root . '/_build/data/transport.settings.php');
$plugin = file_get_contents($root . '/core/components/controlerrorlog/elements/plugins/plugin.controlerrorlog.php');

preg_match("/'control_frontend'\\s*=>\\s*array\\(.*?'value'\\s*=>\\s*(true|false)\\s*,/s", $transport, $transportMatch);
$check(true, isset($transportMatch[1]), 'transport defines control_frontend');
if (isset($transportMatch[1])) {
    $check('false', $transportMatch[1], 'transport default for control_frontend is false');
}

preg_match("/getOption\\('controlerrorlog\\.control_frontend',\\s*null,\\s*(true|false)\\)/", $plugin, $pluginMatch);
$check(true, isset($pluginMatch[1]), 'plugin reads control_frontend with an explicit fallback');
if (isset($pluginMatch[1]) && isset($transportMatch[1])) {
    $check($transportMatch[1], $pluginMatch[1], 'plugin fallback matches transport default for control_frontend');
}

// Spot-check other boolean settings that exist in both transport and plugin.
$booleanSettings = ['enable'];
foreach ($booleanSettings as $key) {
    preg_match("/'" . preg_quote($key, '/') . "'\\s*=>\\s*array\\(.*?'value'\\s*=>\\s*(true|false)\\s*,/s", $transport, $tm);
    preg_match("/getOption\\('controlerrorlog\\." . preg_quote($key, '/') . "',\\s*null,\\s*(true|false)\\)/", $plugin, $pm);
    $check(true, isset($tm[1]), 'transport defines ' . $key);
    $check(true, isset($pm[1]), 'plugin reads ' . $key . ' with an explicit fallback');
    if (isset($tm[1], $pm[1])) {
        $check($tm[1], $pm[1], 'plugin fallback matches transport default for ' . $key);
    }
}

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
