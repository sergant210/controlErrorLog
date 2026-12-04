<?php

/**
 * Standalone regression test for the rendered log cache (#41).
 *
 * Run: php tests/cache-test.php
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

class celCacheTestCacheManager
{
    public $data = [];
    public $calls = ['get' => 0, 'set' => 0, 'delete' => 0];

    public function get($key)
    {
        $this->calls['get']++;

        return isset($this->data[$key]) ? $this->data[$key] : null;
    }

    public function set($key, $value, $ttl = 0)
    {
        $this->calls['set']++;
        $this->data[$key] = $value;

        return true;
    }

    public function delete($key)
    {
        $this->calls['delete']++;
        unset($this->data[$key]);

        return true;
    }
}

class celCacheTestLexicon
{
    public $language = 'en';

    public function load($topic)
    {
        return true;
    }

    public function translate($key)
    {
        return $this->language . ':' . $key;
    }
}

class modX
{
    protected $config;
    /** @var celCacheTestCacheManager */
    public $cacheManager;
    /** @var celCacheTestLexicon */
    public $lexicon;
    /** @var array Empty means all permissions are granted. */
    public $permissions = [];

    public function __construct(array $config = [], $cacheManager = null)
    {
        $this->config = $config;
        $this->cacheManager = $cacheManager ?: new celCacheTestCacheManager();
        $this->lexicon = new celCacheTestLexicon();
    }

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
        return null;
    }

    public function hasPermission($permission)
    {
        return empty($this->permissions) || !empty($this->permissions[$permission]);
    }

    public function getCacheManager()
    {
        return $this->cacheManager;
    }

    public function lexicon($key, array $params = [])
    {
        return $this->lexicon->translate($key);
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

    public function success($message = '', $object = [])
    {
        return ['success' => true, 'message' => $message, 'object' => $object];
    }

    public function failure($message = '', $object = [])
    {
        return ['success' => false, 'message' => $message, 'object' => $object];
    }
}

require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/get.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/clear.class.php';

class celCacheTestGetProcessor extends controlErrorLogGetProcessor
{
    public $templateDir;
    public $readCalls = 0;
    public $renderCalls = 0;

    protected function getTemplatePath($tpl)
    {
        return $this->templateDir . '/' . $tpl;
    }

    protected function readFile($path)
    {
        $this->readCalls++;

        yield file_get_contents($path);
    }

    protected function render(array $data)
    {
        $this->renderCalls++;

        return 'HTML:' . md5(serialize([
            $this->getFileHash(),
            $this->getTemplateName(),
            $this->getDateFormat(),
            $this->getLexiconStrings(),
            (bool)$this->modx->getOption('controlerrorlog.format_output', null, true),
            count($data),
        ]));
    }
}

$tmp = sys_get_temp_dir() . '/cel-cache-test-' . getmypid();
$templates = $tmp . '/templates';
mkdir($templates, 0777, true);
$log = $tmp . '/error.log';
file_put_contents($log, "[2026-12-04 10:00:00] one\n");
file_put_contents($templates . '/a.tpl', 'template A');
file_put_contents($templates . '/b.tpl', 'template B');
clearstatcache(true, $log);

$config = [
    'error_log_filepath' => $tmp . '/',
    'error_log_filename' => 'error.log',
    'controlerrorlog.cache_table' => true,
    'controlerrorlog.format_output' => true,
    'controlerrorlog.tpl' => 'a.tpl',
    'date_format' => '%Y-%m-%d',
];
$cache = new celCacheTestCacheManager();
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

$run = function (array $options, $language = 'en') use ($config, $cache, $templates) {
    $modx = new modX(array_merge($config, $options), $cache);
    $modx->lexicon->language = $language;
    $processor = new celCacheTestGetProcessor($modx);
    $processor->templateDir = $templates;

    return [$processor->process(), $processor];
};

list($first, $firstProcessor) = $run([]);
$check(1, $firstProcessor->renderCalls, 'first request renders the log');
$check(false, $first['object']['from_cache'], 'first request is not from cache');
$check(1, $cache->calls['set'], 'first request stores the rendered HTML');
$check(true, isset($cache->data[controlErrorLogProcessor::CACHE_KEY]['signature']), 'cache payload contains a signature');
$firstHtml = $first['object']['log'];

list($second, $secondProcessor) = $run([]);
$check(0, $secondProcessor->renderCalls, 'second request does not render');
$check(0, $secondProcessor->readCalls, 'second request does not read the log');
$check(true, $second['object']['from_cache'], 'second request is from cache');
$check($firstHtml, $second['object']['log'], 'second request reuses cached HTML');

list($newTpl) = $run(['controlerrorlog.tpl' => 'b.tpl']);
$check(false, $newTpl['object']['from_cache'], 'changing tpl invalidates the cache');
$check(false, $newTpl['object']['log'] === $firstHtml, 'changing tpl returns fresh HTML');
$run([]);

list($newDate) = $run(['date_format' => '%d.%m.%Y']);
$check(false, $newDate['object']['from_cache'], 'changing date_format invalidates the cache');
$check(false, $newDate['object']['log'] === $firstHtml, 'changing date_format returns fresh HTML');
$run([]);

list($newLanguage) = $run([], 'ru');
$check(false, $newLanguage['object']['from_cache'], 'changing lexicon language invalidates the cache');
$check(false, $newLanguage['object']['log'] === $firstHtml, 'changing language returns fresh HTML');
$run([]);

list($raw) = $run(['controlerrorlog.format_output' => false]);
$check(false, $raw['object']['from_cache'], 'raw output bypasses the rendered cache');
$check(file_get_contents($log), $raw['object']['log'], 'raw output is the log file content');

file_put_contents($log, "[2026-12-04 10:01:00] two\n");
clearstatcache(true, $log);
list($newFile) = $run([]);
$check(false, $newFile['object']['from_cache'], 'changing the log file invalidates the cache');
$check(false, $newFile['object']['log'] === $firstHtml, 'changing the log file returns fresh HTML');

$disabledCache = new celCacheTestCacheManager();
$disabledModx = new modX(array_merge($config, ['controlerrorlog.cache_table' => false]), $disabledCache);
$disabledProcessor = new celCacheTestGetProcessor($disabledModx);
$disabledProcessor->templateDir = $templates;
$disabledProcessor->process();
$check([0, 0, 0], array_values($disabledCache->calls), 'disabled cache never touches the cache manager');

$clearModx = new modX($config, $cache);
$clearProcessor = new controlErrorLogClearProcessor($clearModx);
$clearProcessor->process();
$check(1, $cache->calls['delete'], 'clear removes the rendered cache');
$check(false, isset($cache->data[controlErrorLogProcessor::CACHE_KEY]), 'clear leaves no cached payload');

foreach ([$log, $templates . '/a.tpl', $templates . '/b.tpl'] as $file) {
    unlink($file);
}
rmdir($templates);
rmdir($tmp);

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
