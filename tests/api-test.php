<?php

/**
 * Standalone regression test for the public API token boundary (#40).
 *
 * Runs api.php in isolated PHP processes with MODX stubs so header(), exit()
 * and the JSON body are exercised for real.
 *
 * Run: php tests/api-test.php
 */

require_once __DIR__ . '/checker.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/cel-api-test-' . getmypid();
$core = $tmp . '/core/model/modx';
$docRoot = $tmp . '/public/assets/components/controlerrorlog';
$downloadFile = $tmp . '/download.log';
$realLog = $tmp . '/logs/error.log';
mkdir($core, 0777, true);
mkdir($docRoot, 0777, true);
mkdir($tmp . '/core/components/controlerrorlog', 0777, true);
mkdir($tmp . '/logs', 0777, true);
file_put_contents($downloadFile, "downloaded log\n");
file_put_contents($realLog, "real log content\n");

file_put_contents($tmp . '/config.core.php', '<?php define("MODX_CORE_PATH", ' . var_export($tmp . '/core/', true) . ');');
copy($root . '/core/components/controlerrorlog/bootstrap.php', $tmp . '/core/components/controlerrorlog/bootstrap.php');
copy($root . '/assets/components/controlerrorlog/bootstrap-locator.php', $docRoot . '/bootstrap-locator.php');
copy($root . '/assets/components/controlerrorlog/api.php', $docRoot . '/api.php');
file_put_contents($core . '/modx.class.php', <<<'STUB'
<?php
class celApiTestLexicon
{
    public function load($topic)
    {
        return true;
    }
}

class xPDO
{
    const OPT_CACHE_PATH = 'cache_path';
}

class xPDOCacheManager
{
    const LOG_DIR = 'logs/';
}

class modProcessor
{
    protected $modx;
    protected $properties = [];

    public function __construct($modx, array $properties = [])
    {
        $this->modx = $modx;
        $this->properties = $properties;
    }

    public function getProperty($key, $default = null)
    {
        return array_key_exists($key, $this->properties) ? $this->properties[$key] : $default;
    }

    public function success($message = '', $object = [])
    {
        return ['success' => true, 'message' => $message, 'object' => $object];
    }

    public function failure($message = '', $object = [])
    {
        return ['success' => false, 'message' => $message, 'object' => $object];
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
        return empty($this->response['success']);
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
        if ($key === 'controlerrorlog_core_path') {
            return getenv('CEL_CORE_PATH');
        }
        if ($key === 'cache_path') {
            return getenv('CEL_DOWNLOAD_DIR') . '/';
        }

        return $default;
    }

    public function hasPermission($permission)
    {
        return getenv('CEL_DENY_VIEW') !== '1' || $permission !== 'error_log_view';
    }

    public function runProcessor($action, array $properties = [], array $options = [])
    {
        if ($action === 'web/download' && getenv('CEL_REAL') === '1') {
            $path = getenv('CEL_CORE_PATH') . 'processors/';
            require_once getenv('CEL_CORE_PATH') . 'processors/controlerrorlog.php';
            require_once $path . 'mgr/download.class.php';
            require_once $path . 'web/download.class.php';
            $processor = new controlErrorLogWebDownloadProcessor($this, $properties);
            if (!$processor->checkPermissions()) {
                return new modProcessorResponse($this, [
                    'success' => false,
                    'message' => 'Access denied',
                    'object' => [],
                ]);
            }

            return new modProcessorResponse($this, $processor->process());
        }
        if ($action === 'web/download' && getenv('CEL_CASE') === 'download-denied') {
            return new modProcessorResponse($this, [
                'success' => false,
                'message' => 'Access denied by processor',
                'object' => [],
            ]);
        }
        if ($action === 'web/download') {
            $file = getenv('CEL_DOWNLOAD_FILE');

            return new modProcessorResponse($this, [
                'success' => true,
                'message' => '',
                'object' => [
                    'download' => true,
                    'file' => $file,
                    'headers' => [
                        'Content-Type' => 'application/octet-stream',
                        'Content-Length' => (string)filesize($file),
                        'Content-Disposition' => 'attachment; filename="download.log"',
                    ],
                ],
            ]);
        }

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
$_SESSION['controlerrorlog']['token'] = 'server-secret';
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
    case 'wrong-token':
        $_POST['token'] = 'wrong';
        break;
    case 'download-denied':
    case 'download-ok':
    case 'download-policy-denied':
    case 'download-real-ok':
        $_POST['action'] = 'web/download';
        $_POST['token'] = 'server-secret';
        $_POST['file'] = 'error.log';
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
    'wrong-token' => [
        'status' => 403,
        'body' => ['success' => false, 'message' => 'Access denied'],
        'label' => 'wrong token returns 403 JSON',
    ],
    'download-policy-denied' => [
        'status' => 403,
        'body' => ['success' => false, 'message' => 'Access denied', 'object' => []],
        'label' => 'real permission policy denies a download through api.php',
    ],
    'download-denied' => [
        'status' => 403,
        'body' => ['success' => false, 'message' => 'Access denied by processor', 'object' => []],
        'label' => 'denied download returns a normal JSON failure',
    ],
    'download-ok' => [
        'status' => 200,
        'body' => "downloaded log\n",
        'label' => 'successful download streams the log',
        'raw' => true,
    ],
    'download-real-ok' => [
        'status' => 200,
        'body' => "real log content\n",
        'label' => 'real processor response streams through api.php',
        'raw' => true,
    ],
];

$check = celTestMakeChecker($failures);

foreach ($cases as $case => $expectation) {
    $command = 'env'
        . ' CEL_DOC_ROOT=' . escapeshellarg($docRoot)
        . ' CEL_CORE_PATH=' . escapeshellarg($root . '/core/components/controlerrorlog/')
        . ' CEL_API_FILE=' . escapeshellarg($docRoot . '/api.php')
        . ' CEL_CASE=' . escapeshellarg($case)
        . ' CEL_DOWNLOAD_FILE=' . escapeshellarg($downloadFile)
        . ' CEL_DOWNLOAD_DIR=' . escapeshellarg($tmp)
        . ' CEL_REAL=' . (in_array($case, ['download-policy-denied', 'download-real-ok'], true) ? '1' : '0')
        . ' CEL_DENY_VIEW=' . ($case === 'download-policy-denied' ? '1' : '0')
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
    if (!empty($expectation['raw'])) {
        $check($expectation['body'], $stdout, $case . ' streamed download body');
    } else {
        $check($expectation['body'], json_decode($stdout, true), $case . ' token JSON body');
    }
    $check(false, strpos($stderr . $stdout, 'TypeError') !== false, $case . ' token has no TypeError');
    $check(false, strpos($stderr, 'Fatal error') !== false, $case . ' token has no fatal error');
    $check(0, $exitCode, $case . ' token exits cleanly');
}

foreach ([
    $tmp . '/runner.php',
    $tmp . '/config.core.php',
    $core . '/modx.class.php',
    $tmp . '/core/components/controlerrorlog/bootstrap.php',
    $docRoot . '/bootstrap-locator.php',
    $docRoot . '/api.php',
    $downloadFile,
    $realLog,
] as $file) {
    unlink($file);
}
rmdir($tmp . '/logs');
rmdir($tmp . '/core/components/controlerrorlog');
rmdir($tmp . '/core/components');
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
