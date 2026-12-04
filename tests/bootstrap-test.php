<?php

/**
 * Standalone regression test for the shared MODX bootstrap (#43).
 *
 * Run: php tests/bootstrap-test.php
 */
require_once dirname(__DIR__) . '/core/components/controlerrorlog/bootstrap.php';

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

$tmp = sys_get_temp_dir() . '/cel-bootstrap-test-' . getmypid();
$site = $tmp . '/var/www/site';
$public = $site . '/public/assets/components/controlerrorlog';
$component = $site . '/core/components/controlerrorlog';
$cron = $component . '/cron';
$model = $site . '/core/model/modx';
foreach ([$public, $cron, $model] as $dir) {
    mkdir($dir, 0777, true);
}

$configFile = $site . '/config.core.php';
file_put_contents($configFile, '<?php define("MODX_CORE_PATH", ' . var_export($site . '/core/', true) . ');');
file_put_contents($model . '/modx.class.php', <<<'STUB'
<?php
class xPDO
{
    const OPT_CACHE_PATH = 'cache_path';
}

class xPDOCacheManager
{
    const LOG_DIR = 'logs/';
}

class celBootstrapTestLexicon
{
    public function load($topic)
    {
        return true;
    }

    public function translate($key, array $params = [])
    {
        return $key;
    }
}

class celBootstrapTestCache
{
    public function get($key)
    {
        return null;
    }

    public function set($key, $value, $ttl = 0)
    {
        return true;
    }
}

class modX
{
    public $lexicon;
    public $cacheManager;

    public function __construct()
    {
        $this->lexicon = new celBootstrapTestLexicon();
        $this->cacheManager = new celBootstrapTestCache();
    }

    public function initialize($context)
    {
    }

    public function getService()
    {
    }

    public function getCacheManager()
    {
        return $this->cacheManager;
    }

    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        if ($key === 'error_log_filepath') {
            return sys_get_temp_dir() . '/';
        }
        if ($key === 'error_log_filename') {
            return 'cel-bootstrap-missing.log';
        }

        return $default;
    }

    public function lexicon($key, array $params = [])
    {
        return $this->lexicon->translate($key);
    }
}
STUB
);

$check($configFile, celFindModxConfig([$public]), 'config is found from a deep web path');
$check($configFile, celFindModxConfig([$public, $site . '/public']), 'config is found from multiple start dirs');
$check($configFile, celFindModxConfig([$cron]), 'config is found from the cron path');
$check(null, celFindModxConfig([$tmp . '/missing']), 'missing start dir returns null');
$check(null, celFindModxConfig(['']), 'empty start dir returns null');

$modx = celBootstrapModx([$public]);
$check(true, $modx instanceof modX, 'bootstrap returns an initialized modX');

foreach (['bootstrap.php', 'errorlognotifier.php', 'logpath.php'] as $file) {
    copy(dirname(__DIR__) . '/core/components/controlerrorlog/' . $file, $component . '/' . $file);
}
copy(dirname(__DIR__) . '/core/components/controlerrorlog/cron/checkerrorlog.php', $cron . '/checkerrorlog.php');

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cron . '/checkerrorlog.php');
$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$process = proc_open($command, $descriptors, $pipes);
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
$check(0, $exitCode, 'cron entry point works with a deeper site root');
$check('', $stdout, 'cron prints nothing for a missing log');
$check('', $stderr, 'cron reports no bootstrap error');

$removeTree = function ($dir) use (&$removeTree) {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        if (is_dir($path)) {
            $removeTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
};
$removeTree($tmp);

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
