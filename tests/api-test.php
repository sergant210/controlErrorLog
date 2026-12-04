<?php

/**
 * Standalone regression test for the public API token boundary (#40).
 *
 * Runs api.php in isolated PHP processes with MODX stubs so header(), exit()
 * and the JSON body are exercised for real.
 *
 * Run: php tests/api-test.php
 */

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/cel-api-test-' . getmypid();
$core = $tmp . '/core/model/modx';
$docRoot = $tmp . '/public/assets/components/controlerrorlog';
mkdir($core, 0777, true);
mkdir($docRoot, 0777, true);

file_put_contents($tmp . '/config.core.php', '<?php define("MODX_CORE_PATH", ' . var_export($tmp . '/core/', true) . ');');
file_put_contents($core . '/modx.class.php', <<<'STUB'
<?php
class celApiTestLexicon
{
    public function load($topic)
    {
        return true;
    }
}

class modProcessorResponse
{
    public $response;

    public function __construct($modx, array $response)
    {
        $this->response = $response;
    }

    public function isError()
    {
        return !empty($this->response['success']) && $this->response['success'] === false;
    }
}

class modX
{
    public $lexicon;

    public function __construct()
    {
        $this->lexicon = new celApiTestLexicon();
    }

    public function initialize($context)
    {
    }

    public function getService()
    {
    }

    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        return $key === 'controlerrorlog_core_path' ? getenv('CEL_CORE_PATH') : $default;
    }

    public function runProcessor($action, array $properties = [], array $options = [])
    {
        return new modProcessorResponse($this, [
            'success' => true,
            'message' => '',
            'object' => ['token' => $properties['token']],
        ]);
    }
}
STUB
);

$runner = <<<'RUNNER'
<?php
register_shutdown_function(function () {
    fwrite(STDERR, "\nSTATUS:" . http_response_code() . "\n");
});
$_SERVER['DOCUMENT_ROOT'] = getenv('CEL_DOC_ROOT');
$_POST['action'] = 'web/get';
switch (getenv('CEL_CASE')) {
    case 'missing':
        break;
    case 'empty':
        $_POST['token'] = '';
        break;
    case 'array':
        $_POST['token'] = ['1'];
        break;
    case 'valid':
        $_POST['token'] = 'server-secret';
        break;
}
require getenv('CEL_API_FILE');
RUNNER;
file_put_contents($tmp . '/runner.php', $runner);

$cases = [
    'missing' => ['status' => 403, 'body' => ['success' => false, 'message' => 'Access denied'], 'label' => 'missing token returns 403 JSON'],
    'empty' => ['status' => 403, 'body' => ['success' => false, 'message' => 'Access denied'], 'label' => 'empty token returns 403 JSON'],
    'array' => ['status' => 403, 'body' => ['success' => false, 'message' => 'Access denied'], 'label' => 'array token returns 403 JSON'],
    'valid' => ['status' => 200, 'body' => ['success' => true, 'message' => '', 'object' => ['token' => 'server-secret']], 'label' => 'valid token reaches the processor'],
];

$failures = 0;
$check = function ($expected, $actual, $label) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "not ok - {$label}\n";
        echo '  expected: ' . var_export($expected, true) . "\n";
        echo '  actual:   ' . var_export($actual, true) . "\n";
    } else {
        echo "ok - {$label}\n";
    }
};

foreach ($cases as $case => $expectation) {
    $command = 'env'
        . ' CEL_DOC_ROOT=' . escapeshellarg($docRoot)
        . ' CEL_CORE_PATH=' . escapeshellarg($root . '/core/components/controlerrorlog/')
        . ' CEL_API_FILE=' . escapeshellarg($root . '/assets/components/controlerrorlog/api.php')
        . ' CEL_CASE=' . escapeshellarg($case)
        . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp . '/runner.php');

    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        $check($expectation['label'], 'proc_open failed', 'api.php starts for case ' . $case);
        continue;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    preg_match('/STATUS:(\d+)/', $stderr, $match);
    // CLI leaves http_response_code() unset when api.php does not set it (success path).
    $status = isset($match[1]) ? (int)$match[1] : 200;
    $check($expectation['status'], $status, $expectation['label']);
    $check($expectation['body'], json_decode($stdout, true), $case . ' token JSON body');
    $check(false, strpos($stderr . $stdout, 'TypeError') !== false, $case . ' token has no TypeError');
    $check(false, strpos($stderr, 'Fatal error') !== false, $case . ' token has no fatal error');
    $check(0, $exitCode, $case . ' token exits cleanly');
}

foreach ([$tmp . '/runner.php', $tmp . '/config.core.php', $core . '/modx.class.php'] as $file) {
    unlink($file);
}
rmdir($core);
rmdir(dirname($core));
rmdir(dirname(dirname($core)));
rmdir($docRoot);
rmdir(dirname($docRoot));
rmdir(dirname(dirname($docRoot)));
rmdir(dirname(dirname(dirname($docRoot))));
rmdir($tmp);

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
