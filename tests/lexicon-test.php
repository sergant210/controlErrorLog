<?php

/**
 * Standalone regression test for lexicon completeness and the Dutch translation.
 *
 * Run: php tests/lexicon-test.php
 */

require_once __DIR__ . '/checker.php';

$check = celTestMakeChecker($failures);
$base = dirname(__DIR__) . '/core/components/controlerrorlog/lexicon/';

$load = function ($language, $file) use ($base) {
    $_lang = [];
    include $base . $language . '/' . $file . '.inc.php';

    return $_lang;
};

foreach (['default', 'setting'] as $file) {
    $en = $load('en', $file);
    $ru = $load('ru', $file);
    $nl = $load('nl', $file);
    $check([], array_values(array_diff(array_keys($en), array_keys($ru))), $file . ': ru covers every en key');
    $check([], array_values(array_diff(array_keys($en), array_keys($nl))), $file . ': nl covers every en key');
    $check([], array_values(array_diff(array_keys($nl), array_keys($en))), $file . ': nl has no orphan keys');
    // Any nl value identical to en is an untranslated leftover, unless the
    // word is legitimately the same in Dutch.
    $sameAsEnglish = ['errorlog_type'];
    foreach ($en as $key => $value) {
        if (isset($nl[$key]) && $nl[$key] === $value) {
            $check(true, in_array($key, $sameAsEnglish, true), $file . ': nl translates ' . $key);
        }
    }
}

$nlDefault = $load('nl', 'default');
$expectedDefault = [
    'cel_delete' => 'Verwijderen',
    'cel_copy' => 'Kopie maken',
    'errorlog_date' => 'Datum',
    'errorlog_time' => 'Tijd',
    'errorlog_def' => 'Beschrijving',
    'errorlog_file' => 'Bestand',
    'errorlog_line' => 'Regel',
];
foreach ($expectedDefault as $key => $value) {
    $check($value, isset($nlDefault[$key]) ? $nlDefault[$key] : null, 'nl default: ' . $key);
}

$nlSetting = $load('nl', 'setting');
foreach (['allow_copy_deletion', 'css_file', 'js_file', 'enable'] as $key) {
    $label = 'controlerrorlog.' . $key;
    $check(true, !empty($nlSetting['setting_' . $label]), 'nl setting: ' . $label);
    $check(true, !empty($nlSetting['setting_' . $label . '_desc']), 'nl setting: ' . $label . '_desc');
}

if ($failures > 0) {
    echo "\n{$failures} check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
