<?php

/**
 * Standalone regression test for the download processor contract (#44).
 *
 * The processor only describes the log; the responder emits headers and the
 * file through injectable emitters, so no real header is sent and no process
 * is terminated by the test.
 *
 * Run: php tests/download-test.php
 */

require_once __DIR__ . '/checker.php';
require_once __DIR__ . '/stubs.php';

$root = dirname(__DIR__);
require_once $root . '/core/components/controlerrorlog/logpath.php';
require_once $root . '/core/components/controlerrorlog/permissionpolicy.php';
require_once $root . '/core/components/controlerrorlog/downloadresponder.php';
require_once $root . '/core/components/controlerrorlog/processors/controlerrorlog.php';
require_once $root . '/core/components/controlerrorlog/processors/mgr/download.class.php';
require_once $root . '/core/components/controlerrorlog/processors/mgr/clear.class.php';
require_once $root . '/core/components/controlerrorlog/processors/web/download.class.php';

$check = celTestMakeChecker($failures);

$tmp = sys_get_temp_dir() . '/cel-download-test-' . getmypid();
mkdir($tmp, 0777, true);
$main = $tmp . '/error.log';
$copy = $tmp . '/copy.log';
file_put_contents($main, "main log\n");
file_put_contents($copy, "copy log\n");

$config = [
    'cache_path' => '/site/core/cache/',
    'error_log_filepath' => $tmp . '/',
    'error_log_filename' => 'error.log',
];
$modx = new modX($config);
$modx->context = (object)['key' => 'mgr'];

// Ordinary processor response, not a streamed request.
$result = (new controlErrorLogDownloadProcessor($modx, ['file' => 'error.log']))->process();
$check(true, $result['success'], 'download returns a success response');
$check(true, !empty($result['object']['download']), 'response marks a download');
$check($main, $result['object']['file'], 'response carries the resolved main log');
$check('application/octet-stream', $result['object']['headers']['Content-Type'], 'response carries the content type');
$check((string)filesize($main), $result['object']['headers']['Content-Length'], 'response carries the content length');
$check('attachment; filename="error.log"', $result['object']['headers']['Content-Disposition'], 'response carries a safe disposition');
$check(true, json_encode($result) !== false, 'response is plain JSON data');
$check(false, file_get_contents($main) === '', 'processing the download did not consume the log');

// The response is streamed only by the responder, through injected emitters.
$sentHeaders = [];
$streamed = [];
$responder = new celDownloadResponder(
    function ($line) use (&$sentHeaders) { $sentHeaders[] = $line; },
    function ($file) use (&$streamed) { $streamed[] = $file; }
);
$check(true, $responder->send($result['object']), 'responder accepts the processor response');
$check([$main], $streamed, 'responder streams exactly the resolved file');
$check(
    true,
    in_array('Content-Disposition: attachment; filename="error.log"', $sentHeaders, true),
    'responder emits the response headers'
);
$check(false, (bool)preg_grep('/[\r\n]/', $sentHeaders), 'responder emits no extra header lines');

$sentHeaders = [];
$streamed = [];
$check(false, $responder->send([
    'download' => true,
    'file' => $main,
    'headers' => ['X-Evil' => "value\r\nInjected: 1"],
]), 'responder rejects CRLF in a header value');
$check(false, $responder->send([
    'download' => true,
    'file' => $main,
    'headers' => ['Bad Name' => 'value'],
]), 'responder rejects an invalid header name');
$check([], $sentHeaders, 'invalid headers are not emitted');
$check([], $streamed, 'invalid headers do not stream the file');

$sentHeaders = [];
$streamed = [];
$check(false, $responder->send(['download' => true, 'file' => $tmp . '/missing.log', 'headers' => []]), 'responder rejects a missing file');
$check([], $sentHeaders, 'rejected download emits no headers');
$check([], $streamed, 'rejected download streams nothing');

$missing = (new controlErrorLogDownloadProcessor($modx, ['file' => 'missing.log']))->process();
$check(false, $missing['success'], 'missing log returns a processor failure');

$disposition = celDownloadContentDisposition("evil.log\r\nX-Injected: 1\".log");
$check(false, strpos($disposition, "\r") !== false || strpos($disposition, "\n") !== false, 'disposition has no CRLF injection');
$check(true, strpos($disposition, "filename*=UTF-8''") !== false, 'disposition keeps the original name encoded');
$check('error.log', celDownloadHeaderFilename(['error.log']), 'non-scalar name falls back to a safe filename');

// Permission matrix: view covers both files, erase permissions do not.
foreach ([
    [['error_log_view' => true], 'error.log', true, 'view allows the main log'],
    [['error_log_view' => true], 'copy.log', true, 'view allows a copy'],
    [['error_copy_erase' => true], 'error.log', false, 'copy erase does not allow the main log download'],
    [['error_copy_erase' => true], 'copy.log', false, 'erase does not allow a download'],
    [['error_log_view' => false, 'error_copy_erase' => true], 'copy.log', false, 'explicit view denial is respected'],
] as $case) {
    $caseModx = new modX($config);
    $caseModx->context = (object)['key' => 'mgr'];
    $caseModx->permissions = $case[0];
    $processor = new controlErrorLogDownloadProcessor($caseModx, ['file' => $case[1]]);
    $check($case[2], $processor->checkPermissions(), $case[3]);
}

// The manager route stays manager-only; the API route is guarded by the token.
$webContextModx = new modX($config);
$webContextModx->context = (object)['key' => 'web'];
$check(
    false,
    (new controlErrorLogDownloadProcessor($webContextModx))->checkPermissions(),
    'mgr/download refuses a web context'
);
$_SESSION['controlerrorlog']['token'] = 'session-secret';
$check(
    false,
    (new controlErrorLogWebDownloadProcessor($webContextModx, ['token' => 'wrong']))->checkPermissions(),
    'web/download refuses a wrong token'
);
$check(
    true,
    (new controlErrorLogWebDownloadProcessor($webContextModx, ['token' => 'session-secret']))->checkPermissions(),
    'web/download accepts the session token'
);
$noViewModx = new modX($config);
$noViewModx->context = (object)['key' => 'web'];
$noViewModx->permissions = ['error_log_view' => false];
$check(
    false,
    (new controlErrorLogWebDownloadProcessor($noViewModx, ['token' => 'session-secret']))->checkPermissions(),
    'web/download refuses a user without error_log_view'
);
unset($_SESSION['controlerrorlog']);

$clearModx = new modX($config);
$clearModx->permissions = ['error_log_erase' => true];
$check(true, (new controlErrorLogClearProcessor($clearModx, ['file' => 'error.log']))->checkPermissions(), 'erase allows clearing the main log');
$check(false, (new controlErrorLogClearProcessor($clearModx, ['file' => 'copy.log']))->checkPermissions(), 'erase does not allow clearing a copy');
$clearModx->permissions = ['error_copy_erase' => true];
$check(false, (new controlErrorLogClearProcessor($clearModx, ['file' => 'error.log']))->checkPermissions(), 'copy erase does not allow clearing the main log');
$check(true, (new controlErrorLogClearProcessor($clearModx, ['file' => 'copy.log']))->checkPermissions(), 'copy erase allows clearing a copy');

$location = celGetLocation($modx);
$check(false, $location->isMainPath(''), 'an unresolved path is not the main log');
$check(true, $location->isMainPath($main), 'the resolved main log is recognized');
$check(false, $location->isMainPath($copy), 'a copy is not the main log');
$caseVariantExpected = DIRECTORY_SEPARATOR === '\\' || PHP_OS === 'Darwin';
$check($caseVariantExpected, $location->isMainPath($tmp . '/ERROR.LOG'), 'case alias follows filesystem comparison rules');
$check(true, $location->samePath($main, $main), 'samePath compares the configured main log with itself');
$check(false, $location->samePath($main, $copy), 'samePath separates a copy from the main log');
$check('0', celDownloadResponder::headersFor($tmp . '/missing.log')['Content-Length'], 'missing file does not produce an empty Content-Length');
$check('', $location->resolve("evil\0.log"), 'NUL byte in a request is rejected');
$check(false, (new controlErrorLogDownloadProcessor($modx, ['file' => "evil\0.log"]))->process()['success'], 'NUL request returns a failure');

$alt = $tmp . '/ERROR.log';
if (DIRECTORY_SEPARATOR === '\\' || PHP_OS === 'Darwin') {
    $check(true, !file_exists($alt) || $location->samePath($alt, $main), 'case alias stays the same file on case-insensitive systems');
} else {
    file_put_contents($alt, "other\n");
    $check(false, $location->samePath($main, $alt), 'distinct case-sensitive files are not treated as one path');
    unlink($alt);
}

foreach (glob($tmp . '/*') as $file) {
    unlink($file);
}
rmdir($tmp);

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
