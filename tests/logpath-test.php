<?php

/**
 * Standalone regression test for the error log path resolution.
 *
 * Run: php tests/logpath-test.php
 */

class xPDO
{
    const OPT_CACHE_PATH = 'cache_path';
}

class xPDOCacheManager
{
    const LOG_DIR = 'logs/';
}

class modX
{
    protected $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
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
}

class modProcessor
{
    protected $modx;

    public function __construct($modx)
    {
        $this->modx = $modx;
    }

    public function getProperty($key, $default = null)
    {
        return $default;
    }
}

require_once dirname(__DIR__) . '/core/components/controlerrorlog/logpath.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/controlerrorlog.php';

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
}

$failures = 0;
$check = function ($expected, $actual, $name) use (&$failures) {
    if ($expected === $actual) {
        echo "ok - {$name}\n";
    } else {
        $failures++;
        echo "not ok - {$name}\n";
        echo "  expected: {$expected}\n";
        echo "  actual:   {$actual}\n";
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
    '/var/log/error_2026.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log/']), '../../error_2026.log'),
    'filename is reduced to basename'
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

$processor = new celLogPathTestProcessor(new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => '/var/log/',
    'error_log_filename' => 'site_errors.log',
]));
$check('site_errors.log', $processor->filename(), 'processor uses custom log filename');
$check('/var/log/site_errors.log', $processor->path($processor->filename()), 'processor uses custom path and filename');

// Note: placeholders like {core_path} in error_log_filepath are resolved by
// MODX (modCacheManager::generateConfig) before getOption() sees the value.

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
