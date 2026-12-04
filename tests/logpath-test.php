<?php

/**
 * Standalone regression test for the error log path resolution.
 *
 * Run: php tests/logpath-test.php
 */

if (!defined('MODX_CORE_PATH')) {
    define('MODX_CORE_PATH', '/site/core/');
}

class xPDO
{
    const OPT_CACHE_PATH = 'cache_path';
}

class xPDOCacheManager
{
    const LOG_DIR = 'logs/';
}

class celTestCacheManager
{
    public $calls = ['writeFile' => 0, 'delete' => 0, 'set' => 0, 'get' => 0];

    public function writeFile($file, $content)
    {
        $this->calls['writeFile']++;

        return file_put_contents($file, $content) !== false;
    }

    public function delete($key)
    {
        $this->calls['delete']++;

        return true;
    }

    public function set($key, $value, $ttl = 0)
    {
        $this->calls['set']++;

        return true;
    }

    public function get($key)
    {
        $this->calls['get']++;

        return null;
    }
}

class celTestOptions implements ArrayAccess
{
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->data[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return isset($this->data[$offset]) ? $this->data[$offset] : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        $this->data[$offset] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        unset($this->data[$offset]);
    }
}

class celTestLexicon
{
    public function load($topic)
    {
        return true;
    }
}

class celTestProcessorResponse
{
    public $response;

    public function __construct(array $response)
    {
        $this->response = $response;
    }
}

class modX
{
    protected $config;

    /** @var celTestLexicon */
    public $lexicon;

    /** @var celTestCacheManager */
    public $cacheManager;
    protected $logTarget;

    public function __construct(array $config = [], $logTarget = null)
    {
        $this->config = $config;
        $this->logTarget = $logTarget;
        $this->cacheManager = new celTestCacheManager();
        $this->lexicon = new celTestLexicon();
    }

    /** Mirrors xPDO::getOption() semantics, including $skipEmpty. */
    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        $option = null;
        if (is_string($key) && !empty($key)) {
            $found = false;
            if (isset($options[$key])) {
                $found = true;
                $option = $options[$key];
            }
            if ((!$found || ($skipEmpty && $option === '')) && isset($this->config[$key])) {
                $found = true;
                $option = $this->config[$key];
            }
            if (!$found || ($skipEmpty && $option === '')) {
                $option = $default;
            }
        }

        return $option;
    }

    public function getLogTarget()
    {
        return $this->logTarget;
    }

    /** @var array Empty means all permissions are granted. */
    public $permissions = [];

    public function hasPermission($permission)
    {
        return empty($this->permissions) || !empty($this->permissions[$permission]);
    }

    public function getCacheManager()
    {
        return $this->cacheManager;
    }

    public $processorCalls = [];

    public function runProcessor($action, array $properties = [], array $options = [])
    {
        $this->processorCalls[] = ['action' => $action, 'properties' => $properties, 'options' => $options];

        return new celTestProcessorResponse(['object' => [
            'tooLarge' => false,
            'size' => '0Kb',
            'empty' => true,
            'log' => '',
            'messages_count' => 0,
            'format_output' => true,
            'last' => 15,
            'from_cache' => false,
            'tpl' => '<table></table>',
        ]]);
    }
}

class modProcessor
{
    /** @var modX */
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

    public function setProperty($key, $value)
    {
        $this->properties[$key] = $value;
    }

    public function getProperties()
    {
        return $this->properties;
    }

    public function outputArray($array, $total = 0)
    {
        return ['success' => true, 'object' => $array, 'total' => $total];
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

require_once dirname(__DIR__) . '/core/components/controlerrorlog/logpath.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/controlerrorlog.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/getfiles.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/clear.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/copy.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/get.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/web/get.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/web/clear.class.php';

class celLogPathTestProcessor extends controlErrorLogProcessor
{
    public function path($filename = '')
    {
        return $this->getLogPath($filename);
    }

    public function filename()
    {
        return $this->getLogFilename();
    }

    public function file($filename = null)
    {
        return $this->getLogFile($filename);
    }

    public function requested($file)
    {
        return $this->getRequestedLogFile($file);
    }
}

class celGetSpyProcessor extends controlErrorLogGetProcessor
{
    public $calls = [];

    protected function getFromCache()
    {
        $this->calls[] = 'getFromCache';

        return '';
    }

    protected function getRawContent($file)
    {
        $this->calls[] = 'getRawContent';

        return 'raw log';
    }

    protected function getLastLines($lastLines)
    {
        $this->calls[] = 'getLastLines';

        return 'last lines';
    }

    protected function readFile($path)
    {
        $this->calls[] = 'readFile';
        if (false) {
            yield '';
        }
    }

    protected function render(array $data, $cacheable = true)
    {
        $this->calls[] = 'render';

        return 'rendered log';
    }
}

$failures = 0;
$check = function ($expected, $actual, $name) use (&$failures) {
    if ($expected === $actual) {
        echo "ok - {$name}\n";
    } else {
        $failures++;
        echo "not ok - {$name}\n";
        echo "  expected: " . var_export($expected, true) . "\n";
        echo "  actual:   " . var_export($actual, true) . "\n";
    }
};

$cachePath = '/site/core/cache/';
$defaultDir = $cachePath . 'logs/';

$check(
    $defaultDir . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath]), 'error.log'),
    'default path when error_log_filepath is not set'
);
$check(
    $defaultDir,
    celGetLogPath(new modX(['cache_path' => $cachePath]), ''),
    'default directory path when no filename given'
);
$check(
    '/var/log/error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log/']), 'error.log'),
    'custom path with trailing slash'
);
$check(
    '/var/log/error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log']), 'error.log'),
    'custom path without trailing slash'
);
$check(
    '/var/log/error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log///']), 'error.log'),
    'custom path with several trailing slashes'
);
$check(
    'C:\\logs' . DIRECTORY_SEPARATOR . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => 'C:\\logs\\']), 'error.log'),
    'custom path with trailing backslash'
);
$check(
    $defaultDir . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '']), 'error.log'),
    'empty error_log_filepath falls back to default'
);
$check(
    $defaultDir . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '0']), 'error.log'),
    "'0' error_log_filepath falls back to default (MODX empty() semantics)"
);
$check(
    $defaultDir . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => ['/var/log/']]), 'error.log'),
    'non-scalar error_log_filepath falls back to default'
);
$check(
    $defaultDir . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '{cache_path}logs/']), 'error.log'),
    'unresolved placeholder in error_log_filepath is expanded'
);
$check(
    '/var/log/error_2026.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log/']), '../../error_2026.log'),
    'untrusted filename is reduced to basename'
);
$check(
    '/var/log' . DIRECTORY_SEPARATOR,
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log/']), ['error.log']),
    'non-scalar filename does not raise a TypeError'
);
$check(
    'error.log',
    celGetLogFilename(new modX([])),
    'default error_log_filename'
);
$check(
    'site_errors.log',
    celGetLogFilename(new modX(['error_log_filename' => 'site_errors.log'])),
    'custom error_log_filename'
);
$check(
    'error.log',
    celGetLogFilename(new modX(['error_log_filename' => ''])),
    'empty error_log_filename falls back to default'
);
$check(
    'error.log',
    celGetLogFilename(new modX(['error_log_filename' => '0'])),
    "'0' error_log_filename falls back to default"
);
$check(
    'error.log',
    celGetLogFilename(new modX(['error_log_filename' => ['site_errors.log']])),
    'non-scalar error_log_filename falls back to default'
);
$check(
    '/var/log/archive/site_errors.log',
    celGetLogFile(new modX([
        'cache_path' => $cachePath,
        'error_log_filepath' => '/var/log/',
        'error_log_filename' => 'archive/site_errors.log',
    ])),
    'configured filename may contain a subdirectory'
);

$processor = new celLogPathTestProcessor(new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => '/var/log/',
    'error_log_filename' => 'archive/site_errors.log',
]));
$check('archive/site_errors.log', $processor->filename(), 'processor uses custom log filename');
$check('/var/log/archive/site_errors.log', $processor->file(), 'processor uses custom path and filename');
$check('/var/log/archive/site_errors.log', $processor->requested('archive/site_errors.log'), 'configured name is trusted');
$check('/var/log/evil.log', $processor->requested('../../evil.log'), 'request name is still reduced to basename');

// Active log target set at runtime via setLogTarget() has priority over system settings.
$settingConfig = [
    'cache_path' => $cachePath,
    'error_log_filepath' => '/setting/logs/',
    'error_log_filename' => 'setting.log',
];
$target = ['target' => 'FILE', 'options' => ['filepath' => '/runtime/logs/', 'filename' => 'runtime.log']];

$check(
    '/runtime/logs/runtime.log',
    celGetLogFile(new modX($settingConfig, $target)),
    'active FILE target overrides error_log_filepath and error_log_filename'
);
$check(
    '/runtime/logs' . DIRECTORY_SEPARATOR,
    celGetLogPath(new modX($settingConfig, $target), ''),
    'active target filepath is used for the log directory'
);
$check(
    '/runtime/logs/other.log',
    celGetLogPath(new modX($settingConfig, $target), '../other.log'),
    'request filename is still reduced to basename with an active target'
);
$check(
    '/setting/logs/setting.log',
    celGetLogFile(new modX($settingConfig, 'FILE')),
    'string log target falls back to settings'
);
$check(
    '/setting/logs/setting.log',
    celGetLogFile(new modX($settingConfig, ['options' => $target['options']])),
    'target without the FILE marker falls back to settings'
);
$check(
    '/setting/logs/setting.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'ECHO', 'options' => $target['options']])),
    'non-FILE target falls back to settings'
);
$check(
    '/setting/logs/runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filename' => 'runtime.log']])),
    'partial target options override only the matching setting'
);
$check(
    '/runtime/logs/setting.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => '/runtime/logs/']])),
    'empty target filename falls back to the setting'
);
$check(
    '/setting/logs/runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => ['/runtime/logs/'], 'filename' => 'runtime.log']])),
    'non-scalar target filepath falls back to the setting'
);
$check(
    '/runtime/logsruntime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => '/runtime/logs', 'filename' => 'runtime.log']])),
    'runtime target filepath is concatenated literally, without adding a separator'
);
$check(
    '{cache_path}logs/runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => '{cache_path}logs/', 'filename' => 'runtime.log']])),
    'placeholders in a runtime target filepath are not resolved (xPDO writes them literally)'
);
$check(
    'C:\\logs\\runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => 'C:\\logs\\', 'filename' => 'runtime.log']])),
    'windows runtime target filepath is used literally'
);
$check(
    '/runtime/logs/archive/runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => '/runtime/logs/', 'filename' => 'archive/runtime.log']])),
    'active target filename may contain a subdirectory'
);
$check(
    '/runtime/logs/runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filename' => '../../runtime.log', 'filepath' => '/runtime/logs/']])),
    'traversal segments are stripped from runtime target filenames'
);
$check(
    '/setting/logs/setting.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => []])),
    'empty target options fall back to settings'
);
$check(
    '/runtime/logs/runtime.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => new celTestOptions($target['options'])])),
    'ArrayAccess target options are supported'
);
$check(
    '/runtime/logs/0',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => '/runtime/logs/', 'filename' => '0']])),
    "'0' is a valid runtime target filename (xPDO uses isset())"
);
$check(
    '/runtime/logs/setting.log',
    celGetLogFile(new modX($settingConfig, ['target' => 'FILE', 'options' => ['filepath' => '/runtime/logs/', 'filename' => ['runtime.log']]])),
    'non-scalar runtime target filename falls back to the setting'
);

$runtimeProcessor = new celLogPathTestProcessor(new modX($settingConfig, $target));
$check('/runtime/logs/runtime.log', $runtimeProcessor->file(), 'processor follows the active log target');
$check('/runtime/logs/other.log', $runtimeProcessor->requested('other.log'), 'processor uses target path for request names');

// Permissions and unsafe request paths (#26).
$permTmp = sys_get_temp_dir() . '/cel-perm-test-' . getmypid();
mkdir($permTmp . '/archive', 0777, true);
$permModx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $permTmp . '/',
    'error_log_filename' => 'archive/site_errors.log',
]);
$permModx->permissions = ['error_log_view' => true, 'error_copy_erase' => true];
file_put_contents($permTmp . '/archive/site_errors.log', "errors\n");
$permPath = new celLogPathTestProcessor($permModx);
$check(false, (new controlErrorLogClearProcessor($permModx))->checkPermissions(), 'main log requires error_log_erase');
$check(
    true,
    (new controlErrorLogClearProcessor($permModx, ['file' => 'archive/site_errors_copy.log']))->checkPermissions(),
    'copy requires only error_copy_erase'
);
$check(
    true,
    $permPath->requested('archive\\site_errors.log') !== $permTmp . '/archive/site_errors.log',
    'backslash alias does not resolve to the main log'
);
$check(
    true,
    (new controlErrorLogClearProcessor($permModx, ['file' => 'archive\\site_errors.log']))->checkPermissions(),
    'backslash alias is treated as a copy path'
);
$check('', $permPath->requested('/etc/passwd'), 'absolute request path without .log is rejected');
$check('', $permPath->requested('archive'), 'directory name is not accepted as a log file');
$check('', $permPath->requested(['error.log']), 'non-scalar request value is rejected');
$check(
    false,
    strpos($permPath->requested('..\\..\\etc\\passwd'), '/etc/') === 0,
    'backslash traversal cannot escape the log directory'
);
foreach (glob($permTmp . '/archive/*') as $file) {
    unlink($file);
}
rmdir($permTmp . '/archive');
foreach (glob($permTmp . '/*') as $file) {
    unlink($file);
}
rmdir($permTmp);

// Integration: the actual mgr processors with a custom path and a filename in a subdirectory.
$tmp = sys_get_temp_dir() . '/cel-logpath-test-' . getmypid();
mkdir($tmp . '/archive', 0777, true);
$modx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $tmp,
    'error_log_filename' => 'archive/site_errors.log',
]);
$mainLog = $tmp . '/archive/site_errors.log';
$copyLog = $tmp . '/archive/site_errors_old.log';
file_put_contents($mainLog, "main\n");
file_put_contents($copyLog, "old\n");

$filesResponse = (new celSystemErrorLogGetFilesProcessor($modx))->process();
$ids = [];
foreach ($filesResponse['object'] as $file) {
    $ids[] = $file['id'];
}
$check(true, in_array('archive/site_errors.log', $ids, true), 'getfiles lists the configured main log');
$check(true, in_array('archive/site_errors_old.log', $ids, true), 'getfiles lists copies with paths relative to the log directory');

$clearResponse = (new controlErrorLogClearProcessor($modx))->process();
$check('', file_get_contents($mainLog), 'clear empties the configured log, including its subdirectory');
$check("old\n", file_get_contents($copyLog), 'clear leaves copies untouched');

$copyResponse = (new controlErrorLogCopyProcessor($modx))->process();
$copyName = $copyResponse['object']['file'];
$check(1, preg_match('/^archive\/site_errors_\d{8}_\d{6}\.log$/', $copyName), 'copy name derives from the configured filename');
$check(true, file_exists($tmp . '/' . $copyName), 'copy is created next to the configured log');

foreach (glob($tmp . '/archive/*') as $file) {
    unlink($file);
}
foreach (glob($tmp . '/*') as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}
rmdir($tmp . '/archive');
rmdir($tmp);

// The same processors with an active runtime log target.
$targetTmp = sys_get_temp_dir() . '/cel-logpath-target-test-' . getmypid();
mkdir($targetTmp, 0777, true);
$targetOptions = ['filepath' => $targetTmp . '/', 'filename' => 'runtime_errors.log'];
$targetModx = new modX($settingConfig, ['target' => 'FILE', 'options' => $targetOptions]);
$targetLog = celGetLogFile($targetModx);
file_put_contents($targetLog, "runtime\n");
$targetFiles = (new celSystemErrorLogGetFilesProcessor($targetModx))->process();
$targetIds = [];
foreach ($targetFiles['object'] as $file) {
    $targetIds[] = $file['id'];
}
$check(true, in_array('runtime_errors.log', $targetIds, true), 'getfiles uses the active target filename');

$targetCopy = (new controlErrorLogCopyProcessor($targetModx))->process();
$check(
    true,
    file_exists($targetTmp . '/' . $targetCopy['object']['file']),
    'copy uses the active target path'
);
$getModx = new modX(
    array_merge($settingConfig, ['controlerrorlog.format_output' => false]),
    ['target' => 'FILE', 'options' => $targetOptions]
);
$getResponse = (new controlErrorLogGetProcessor($getModx))->process();
$check('runtime_errors.log', $getResponse['object']['name'], 'mgr/get uses the active target');

(new controlErrorLogClearProcessor($targetModx))->process();
$check('', file_get_contents($targetLog), 'clear uses the active target path');
foreach (glob($targetTmp . '/*') as $file) {
    unlink($file);
}
rmdir($targetTmp);

// Named log copies (#26).
$copyTmp = sys_get_temp_dir() . '/cel-copy-name-test-' . getmypid();
mkdir($copyTmp, 0777, true);
$copyModx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $copyTmp . '/',
    'error_log_filename' => 'error.log',
]);
file_put_contents($copyTmp . '/error.log', "copy me\n");
$copyProcessor = new controlErrorLogCopyProcessor($copyModx, ['name' => 'Weekly review!']);
$check(
    1,
    preg_match('/^error_\d{8}_\d{6}_Weekly_review\.log$/', $copyProcessor->newName('Weekly review!')),
    'description is sanitized and appended to the copy name'
);
$check(
    1,
    preg_match('/^error_\d{8}_\d{6}_etc_passwd\.log$/', $copyProcessor->newName('../../etc/passwd')),
    'traversal is stripped from the description'
);
$check(
    1,
    preg_match('/^error_\d{8}_\d{6}\.log$/', $copyProcessor->newName(['array'])),
    'non-scalar description is ignored'
);
$check(
    1,
    preg_match('/^error_\d{8}_\d{6}\.log$/', $copyProcessor->newName("\xB1\x31")),
    'invalid UTF-8 description is ignored'
);
$longName = $copyProcessor->newName(str_repeat('障', 100));
$check(
    true,
    strlen($longName) <= 255 && preg_match('//u', $longName) === 1,
    'long UTF-8 description fits into a filename component'
);
$namedCopy = $copyProcessor->process();
$check(true, file_exists($copyTmp . '/' . $namedCopy['object']['file']), 'named copy is created');
$check(
    true,
    strpos($namedCopy['object']['file'], 'Weekly_review') !== false,
    'response contains the described copy name'
);
for ($i = 1; $i <= 3; $i++) {
    $collisionBase = $copyProcessor->newName('Collision');
    file_put_contents(celGetLogFile($copyModx, $collisionBase), 'existing');
    $collision = (new controlErrorLogCopyProcessor($copyModx, ['name' => 'Collision']))->process();
    $check(
        1,
        preg_match('/^' . preg_quote(preg_replace('/\.log$/', '', basename($collisionBase)), '/') . '_' . $i . '\.log$/', $collision['object']['file']),
        'collision ' . $i . ' uses a single numeric suffix'
    );
}

// Copies created next to a log in a subdirectory are returned as relative paths.
mkdir($copyTmp . '/archive', 0777, true);
$subModx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $copyTmp . '/',
    'error_log_filename' => 'archive/site_errors.log',
]);
file_put_contents($copyTmp . '/archive/site_errors.log', "sub\n");
$subCopy = (new controlErrorLogCopyProcessor($subModx, ['name' => 'Sprint']))->process();
$check(
    true,
    strpos($subCopy['object']['file'], 'archive/') === 0,
    'copy in a subdirectory is returned with a relative path'
);
$subProcessor = new celLogPathTestProcessor($subModx);
$check(
    $copyTmp . '/archive/' . basename($subCopy['object']['file']),
    $subProcessor->requested($subCopy['object']['file']),
    'relative copy path resolves to the real file'
);
$check(
    $copyTmp . '/evil.log',
    $subProcessor->requested('../../evil.log'),
    'request traversal is still reduced to basename'
);
foreach (glob($copyTmp . '/archive/*') as $file) {
    unlink($file);
}
rmdir($copyTmp . '/archive');
foreach (glob($copyTmp . '/*') as $file) {
    unlink($file);
}
rmdir($copyTmp);

// Backslashes in a configured subdirectory are normalized for both the file and the response.
$backTmp = sys_get_temp_dir() . '/cel-backslash-test-' . getmypid();
mkdir($backTmp . '/foo/bar', 0777, true);
$backModx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $backTmp . '/',
    'error_log_filename' => 'foo\\bar/site.log',
]);
file_put_contents(celGetLogFile($backModx), "backslash\n");
$backCopy = (new controlErrorLogCopyProcessor($backModx, ['name' => 'Back']))->process();
$check(
    true,
    strpos($backCopy['object']['file'], 'foo/bar/') === 0,
    'backslashes in the configured directory are normalized'
);
$check(
    true,
    file_exists($backTmp . '/' . $backCopy['object']['file']),
    'copy is created at the returned relative path'
);
foreach (glob($backTmp . '/foo/bar/*') as $file) {
    unlink($file);
}
rmdir($backTmp . '/foo/bar');
rmdir($backTmp . '/foo');
rmdir($backTmp);

// Prefix-style active target: only its own files must be listed (#38).
$prefixTmp = sys_get_temp_dir() . '/cel-prefix-test-' . getmypid();
mkdir($prefixTmp, 0777, true);
$prefixModx = new modX(['cache_path' => $cachePath], [
    'target' => 'FILE',
    'options' => ['filepath' => $prefixTmp . '/cel-prefix-', 'filename' => 'main.log'],
]);
file_put_contents($prefixTmp . '/cel-prefix-main.log', "main\n");
file_put_contents($prefixTmp . '/cel-prefix-copy.log', "copy\n");
file_put_contents($prefixTmp . '/unrelated.log', "other\n");
$prefixResponse = (new celSystemErrorLogGetFilesProcessor($prefixModx))->process();
$prefixIds = [];
foreach ($prefixResponse['object'] as $file) {
    $prefixIds[] = $file['id'];
}
$check(2, count($prefixIds), 'prefix mode lists exactly the main log and its copy');
$check(true, in_array('main.log', $prefixIds, true), 'prefix mode returns the main log id');
$check(true, in_array('copy.log', $prefixIds, true), 'prefix mode strips the prefix from copy ids');
$check(false, in_array('unrelated.log', $prefixIds, true), 'unrelated parent-directory logs are not listed');
$check(false, in_array('cel-prefix-main.log', $prefixIds, true), 'the main log is not duplicated');
$prefixPath = new celLogPathTestProcessor($prefixModx);
foreach ($prefixIds as $id) {
    $check($prefixTmp . '/cel-prefix-' . $id, $prefixPath->requested($id), 'prefix id resolves to its real file: ' . $id);
    $check(false, strpos($id, $prefixTmp) !== false, 'prefix id does not leak the full path: ' . $id);
}
$prefixClear = (new controlErrorLogClearProcessor($prefixModx, ['file' => 'main.log']))->process();
$check(true, file_exists($prefixTmp . '/cel-prefix-main.log'), 'prefix main log is not deleted when cleared');
$check('', file_get_contents($prefixTmp . '/cel-prefix-main.log'), 'prefix main log is emptied');
$prefixCopy = (new controlErrorLogCopyProcessor($prefixModx, ['name' => 'Named']))->process();
$check(
    true,
    strpos($prefixCopy['object']['file'], 'main_') === 0,
    'copy id is relative to the prefix'
);
$check(
    true,
    file_exists($prefixTmp . '/cel-prefix-' . $prefixCopy['object']['file']),
    'copy is created inside the prefix location'
);
foreach (glob($prefixTmp . '/*') as $file) {
    unlink($file);
}
rmdir($prefixTmp);

// Configured filenames are normalized before building ids (#38 review).
$normTmp = sys_get_temp_dir() . '/cel-normalized-name-test-' . getmypid();
mkdir($normTmp . '/foo', 0777, true);
$normModx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $normTmp . '/',
    'error_log_filename' => 'foo\\bar.log',
]);
file_put_contents($normTmp . '/foo/bar.log', "main\n");
file_put_contents($normTmp . '/foo/copy.log', "copy\n");
file_put_contents($normTmp . '/unrelated.log', "other\n");
$normIds = [];
foreach ((new celSystemErrorLogGetFilesProcessor($normModx))->process()['object'] as $file) {
    $normIds[] = $file['id'];
}
$check(true, in_array('foo/bar.log', $normIds, true), 'normalized subdirectory id is used for the main log');
$check(true, in_array('foo/copy.log', $normIds, true), 'copy keeps the normalized subdirectory');
$check(false, in_array('bar.log', $normIds, true), 'no duplicate id for the main log');
$check(false, in_array('foo\\bar.log', $normIds, true), 'raw backslash id is not returned');
$check(false, in_array('unrelated.log', $normIds, true), 'unrelated root log is not listed');
foreach (glob($normTmp . '/foo/*') as $file) {
    unlink($file);
}
foreach (glob($normTmp . '/*') as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}
rmdir($normTmp . '/foo');
rmdir($normTmp);

$dotTmp = sys_get_temp_dir() . '/cel-dot-name-test-' . getmypid();
mkdir($dotTmp, 0777, true);
$dotModx = new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => $dotTmp . '/',
    'error_log_filename' => './error.log',
]);
file_put_contents($dotTmp . '/error.log', "dot\n");
$dotIds = [];
foreach ((new celSystemErrorLogGetFilesProcessor($dotModx))->process()['object'] as $file) {
    $dotIds[] = $file['id'];
}
$check(['error.log'], $dotIds, './ segments do not create a duplicate id');
unlink($dotTmp . '/error.log');
rmdir($dotTmp);

// A filepath with a trailing separator is a directory, not a prefix.
$dirTmp = sys_get_temp_dir() . '/cel-dir-target-test-' . getmypid();
mkdir($dirTmp . '/logs', 0777, true);
$dirModx = new modX(['cache_path' => $cachePath], [
    'target' => 'FILE',
    'options' => ['filepath' => $dirTmp . '/logs/', 'filename' => 'error.log'],
]);
file_put_contents($dirTmp . '/logs/error.log', "main\n");
file_put_contents($dirTmp . '/logs/copy.log', "copy\n");
file_put_contents($dirTmp . '/outside.log', "other\n");
$dirIds = [];
foreach ((new celSystemErrorLogGetFilesProcessor($dirModx))->process()['object'] as $file) {
    $dirIds[] = $file['id'];
}
$check(true, in_array('error.log', $dirIds, true), 'directory-style target lists the main log by basename');
$check(true, in_array('copy.log', $dirIds, true), 'directory-style target lists copies');
$check(false, in_array('outside.log', $dirIds, true), 'directory-style target does not list parent files');
foreach (glob($dirTmp . '/logs/*') as $file) {
    unlink($file);
}
unlink($dirTmp . '/outside.log');
rmdir($dirTmp . '/logs');
rmdir($dirTmp);

// Prefix plus a subdirectory in the filename is also a directory-style location.
$subTmp = sys_get_temp_dir() . '/cel-prefix-subdir-test-' . getmypid();
mkdir($subTmp . '/cel-archive', 0777, true);
$subModx = new modX(['cache_path' => $cachePath], [
    'target' => 'FILE',
    'options' => ['filepath' => $subTmp . '/cel-', 'filename' => 'archive/main.log'],
]);
file_put_contents($subTmp . '/cel-archive/main.log', "main\n");
file_put_contents($subTmp . '/cel-archive/copy.log', "copy\n");
$subIds = [];
foreach ((new celSystemErrorLogGetFilesProcessor($subModx))->process()['object'] as $file) {
    $subIds[] = $file['id'];
}
$check(true, in_array('archive/main.log', $subIds, true), 'prefix with subdir filename lists the main log');
$check(true, in_array('archive/copy.log', $subIds, true), 'prefix with subdir filename lists copies');
foreach (glob($subTmp . '/cel-archive/*') as $file) {
    unlink($file);
}
rmdir($subTmp . '/cel-archive');
rmdir($subTmp);

// Extra edge cases from code review: separators, unsafe ids, consumers (#38).
$edgeTmp = sys_get_temp_dir() . '/cel-edge-test-' . getmypid();
mkdir($edgeTmp, 0777, true);

$backModx = new modX(['cache_path' => $cachePath], [
    'target' => 'FILE',
    'options' => ['filepath' => $edgeTmp . '/cel\\', 'filename' => 'main.log'],
]);
file_put_contents($edgeTmp . '/cel\\main.log', "back\n");
file_put_contents($edgeTmp . '/unrelated.log', "other\n");
$backIds = [];
foreach ((new celSystemErrorLogGetFilesProcessor($backModx))->process()['object'] as $file) {
    $backIds[] = $file['id'];
}
$check(['main.log'], $backIds, 'trailing backslash prefix stays in prefix mode on Unix');
$check(
    $edgeTmp . '/cel\\main.log',
    (new celLogPathTestProcessor($backModx))->requested('main.log'),
    'trailing backslash prefix id resolves back to the file'
);

$unsafeModx = new modX(['cache_path' => $cachePath], [
    'target' => 'FILE',
    'options' => ['filepath' => $edgeTmp . '/cel-', 'filename' => 'safe.log'],
]);
file_put_contents($edgeTmp . '/cel-safe.log', "safe\n");
file_put_contents($edgeTmp . '/cel-foo\\bar.log', "unsafe\n");
$unsafeIds = [];
foreach ((new celSystemErrorLogGetFilesProcessor($unsafeModx))->process()['object'] as $file) {
    $unsafeIds[] = $file['id'];
}
$check(false, in_array('foo\\bar.log', $unsafeIds, true), 'unsafe file name is skipped by listFiles');
$check(true, count($unsafeIds) === count(array_unique($unsafeIds)), 'all returned ids are unique');
foreach ($unsafeIds as $id) {
    $check(true, is_file((new celLogPathTestProcessor($unsafeModx))->requested($id)), 'unsafe case id round-trips: ' . $id);
}

$getModx = new modX([
    'cache_path' => $cachePath,
    'controlerrorlog.format_output' => false,
], [
    'target' => 'FILE',
    'options' => ['filepath' => $edgeTmp . '/get-', 'filename' => 'main.log'],
]);
file_put_contents($edgeTmp . '/get-main.log', "line\n");
$getResponse = (new controlErrorLogGetProcessor($getModx))->process();
$check('get-main.log', $getResponse['object']['name'], 'mgr/get reads the prefixed physical file');
$check("line\n", $getResponse['object']['log'], 'mgr/get reads the prefixed log');

$noDeleteModx = new modX([
    'cache_path' => $cachePath,
    'controlerrorlog.allow_copy_deletion' => false,
], [
    'target' => 'FILE',
    'options' => ['filepath' => $edgeTmp . '/keep-', 'filename' => 'main.log'],
]);
file_put_contents($edgeTmp . '/keep-main.log', "main\n");
file_put_contents($edgeTmp . '/keep-copy.log', "copy\n");
(new controlErrorLogClearProcessor($noDeleteModx, ['file' => 'copy.log']))->process();
$check(true, file_exists($edgeTmp . '/keep-copy.log'), 'prefix copy is not deleted when deletion is disabled');
$check('', file_get_contents($edgeTmp . '/keep-copy.log'), 'prefix copy is cleared instead');

foreach (glob($edgeTmp . '/*') as $file) {
    unlink($file);
}
rmdir($edgeTmp);

// Config-only bootstrap must not read, render or cache the log (#39).
$bootTmp = sys_get_temp_dir() . '/cel-bootstrap-test-' . getmypid();
mkdir($bootTmp, 0777, true);
$bootConfig = [
    'cache_path' => $cachePath,
    'error_log_filepath' => $bootTmp . '/',
    'error_log_filename' => 'error.log',
    'controlerrorlog.cache_table' => true,
    'controlerrorlog.format_output' => true,
];
$bootLog = $bootTmp . '/error.log';
file_put_contents($bootLog, "line one\nline two\n");
clearstatcache(true, $bootLog);

$configModx = new modX($bootConfig);
$configSpy = new celGetSpyProcessor($configModx, ['includeContent' => false]);
$configResponse = $configSpy->process();
$check([], $configSpy->calls, 'config-only request never reads, parses or renders the log');
$check([0, 0, 0, 0], array_values($configModx->cacheManager->calls), 'config-only request never touches the cache');
$check('', $configResponse['object']['log'], 'config-only response has no log content');
$check(0, $configResponse['object']['messages_count'], 'config-only response has no message count');
$check(false, $configResponse['object']['from_cache'], 'config-only response is not from cache');
$check('error.log', $configResponse['object']['name'], 'config-only response keeps the log name');
$check('error.log', $configResponse['object']['log_filename'], 'config-only response keeps log_filename');
$check(true, $configResponse['object']['allow_copy_deletion'], 'config-only response keeps copy permissions');
$check(true, strpos($configResponse['object']['tpl'], '<table') !== false, 'config-only response keeps the empty template');
$check(false, $configResponse['object']['empty'], 'config-only response reports a non-empty log');
$check(true, strpos($configResponse['object']['connector_url'], 'connector.php') !== false, 'config-only response keeps the connector URL');

$contentModx = new modX($bootConfig);
$contentSpy = new celGetSpyProcessor($contentModx, ['includeContent' => true]);
$contentResponse = $contentSpy->process();
$check(
    true,
    in_array('getFromCache', $contentSpy->calls, true)
        && in_array('readFile', $contentSpy->calls, true)
        && in_array('render', $contentSpy->calls, true),
    'full request still reads and renders the log'
);
$check('rendered log', $contentResponse['object']['log'], 'full request keeps rendered content');

// A large log: the expensive getLastLines() path must also be skipped.
$bigLog = $bootTmp . '/big.log';
file_put_contents($bigLog, str_repeat('x', 1048576));
clearstatcache(true, $bigLog);
$bigConfig = $bootConfig;
$bigConfig['error_log_filename'] = 'big.log';
$bigConfigModx = new modX($bigConfig);
$bigConfigSpy = new celGetSpyProcessor($bigConfigModx, ['includeContent' => false]);
$bigConfigResponse = $bigConfigSpy->process();
$check([], $bigConfigSpy->calls, 'large log config-only skips getLastLines');
$check(true, $bigConfigResponse['object']['tooLarge'], 'large log is reported as too large');
$check('', $bigConfigResponse['object']['log'], 'large log config-only has no content');
$bigFullModx = new modX($bigConfig);
$bigFullSpy = new celGetSpyProcessor($bigFullModx, ['includeContent' => true]);
$bigFullResponse = $bigFullSpy->process();
$check(true, in_array('getLastLines', $bigFullSpy->calls, true), 'full request reads the last lines of a large log');
$check('last lines', $bigFullResponse['object']['log'], 'full request keeps last-line content');
unlink($bigLog);

// Raw (unformatted) output must be skipped as well in config-only mode.
$rawConfig = $bootConfig;
$rawConfig['controlerrorlog.format_output'] = false;
$rawConfigModx = new modX($rawConfig);
$rawConfigSpy = new celGetSpyProcessor($rawConfigModx, ['includeContent' => false]);
$rawConfigResponse = $rawConfigSpy->process();
$check([], $rawConfigSpy->calls, 'config-only with format_output=false skips raw file reading');
$check('', $rawConfigResponse['object']['log'], 'raw config-only response has no content');
$rawFullModx = new modX($rawConfig);
$rawFullSpy = new celGetSpyProcessor($rawFullModx, ['includeContent' => true]);
$rawFullResponse = $rawFullSpy->process();
$check(true, in_array('getRawContent', $rawFullSpy->calls, true), 'full request with format_output=false reads raw content');
$check('raw log', $rawFullResponse['object']['log'], 'full request keeps raw content');

// web/get must pass includeContent through to mgr/get (#39).
$webModx = new modX($bootConfig);
$webProcessor = new controlErrorLogWebGetProcessor($webModx, ['includeContent' => false, 'token' => 'web-token']);
$webResponse = $webProcessor->process();
$check(1, count($webModx->processorCalls), 'web/get delegates to one processor');
$check('mgr/get', $webModx->processorCalls[0]['action'], 'web/get calls mgr/get');
$check(false, $webModx->processorCalls[0]['properties']['includeContent'], 'web/get passes includeContent=false through');
$check('web-token', $webModx->processorCalls[0]['properties']['token'], 'web/get passes the token through');
$check('', $webResponse['object']['log'], 'web/get response has no log content');
$check(0, $webResponse['object']['messages_count'], 'web/get response has no message count');

// Token validation must reject malformed values before they reach hash_equals (#40).
class celTokenGuardSpy extends controlErrorLogTokenGuard
{
    public static $arguments = [];

    protected static function equals($known, $user)
    {
        self::$arguments = [$known, $user];

        return true;
    }
}

$check(true, controlErrorLogTokenGuard::isRequestToken('server-secret'), 'api boundary accepts a non-empty string token');
$check(false, controlErrorLogTokenGuard::isRequestToken(['1']), 'api boundary rejects an array token');
$check(false, controlErrorLogTokenGuard::isRequestToken(null), 'api boundary rejects a missing token');
$check(false, controlErrorLogTokenGuard::isRequestToken(''), 'api boundary rejects an empty token');
$check(false, controlErrorLogTokenGuard::isRequestToken(0), 'api boundary rejects a numeric token');
$check(false, controlErrorLogTokenGuard::isRequestToken(false), 'api boundary rejects a boolean token');

$_SESSION['controlerrorlog']['token'] = 'server-secret';
$check(true, controlErrorLogTokenGuard::matches('server-secret', 'server-secret'), 'guard accepts a matching token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', 'wrong'), 'guard rejects a wrong token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', ['1']), 'guard rejects an array token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', null), 'guard rejects a missing token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', ''), 'guard rejects an empty token');
$check(false, controlErrorLogTokenGuard::matches(null, 'server-secret'), 'guard rejects a missing session token');
$check(false, controlErrorLogTokenGuard::matches(['1'], 'server-secret'), 'guard rejects a non-string session token');
$check(false, controlErrorLogTokenGuard::matches('', 'server-secret'), 'guard rejects an empty session token');
celTokenGuardSpy::$arguments = [];
celTokenGuardSpy::matches('server-secret', 'server-secret');
$check(['server-secret', 'server-secret'], celTokenGuardSpy::$arguments, 'session token is passed as the known string');

$tokenModx = new modX();
$check(true, (new controlErrorLogWebGetProcessor($tokenModx, ['token' => 'server-secret']))->checkPermissions(), 'web/get accepts a valid token');
$check(false, (new controlErrorLogWebGetProcessor($tokenModx, ['token' => ['1']]))->checkPermissions(), 'web/get rejects an array token');
$check(false, (new controlErrorLogWebGetProcessor($tokenModx))->checkPermissions(), 'web/get rejects a missing token');
$check(false, (new controlErrorLogWebGetProcessor($tokenModx, ['token' => 'wrong']))->checkPermissions(), 'web/get rejects a wrong token');
$check(true, (new controlErrorLogWebClearProcessor($tokenModx, ['token' => 'server-secret']))->checkPermissions(), 'web/clear accepts a valid token');
$check(false, (new controlErrorLogWebClearProcessor($tokenModx, ['token' => null]))->checkPermissions(), 'web/clear rejects a null token');
$check(false, (new controlErrorLogWebClearProcessor($tokenModx, ['token' => 'wrong']))->checkPermissions(), 'web/clear rejects a wrong token');
unset($_SESSION['controlerrorlog']);

file_put_contents($bootLog, '');
clearstatcache(true, $bootLog);
$emptyModx = new modX($bootConfig);
$emptySpy = new celGetSpyProcessor($emptyModx, ['includeContent' => false]);
$emptyResponse = $emptySpy->process();
$check([], $emptySpy->calls, 'empty config-only request still skips reading');
$check('0Kb', $emptyResponse['object']['size'], 'empty log has zero size');
$check(true, $emptyResponse['object']['empty'], 'empty log is reported as empty');
unlink($bootLog);
rmdir($bootTmp);

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
