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

    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        if (is_array($options) && array_key_exists($key, $options)) {
            return (!$skipEmpty || $options[$key] !== '') ? $options[$key] : $default;
        }
        if (array_key_exists($key, $this->config)) {
            return (!$skipEmpty || $this->config[$key] !== '') ? $this->config[$key] : $default;
        }

        return $default;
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
    $defaultDir . 'error.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '']), 'error.log'),
    'empty error_log_filepath falls back to default'
);
$check(
    '/var/log/error_2026.log',
    celGetLogPath(new modX(['cache_path' => $cachePath, 'error_log_filepath' => '/var/log/']), '../../error_2026.log'),
    'filename is reduced to basename'
);

$processor = new celLogPathTestProcessor(new modX([
    'cache_path' => $cachePath,
    'error_log_filepath' => '/var/log/',
]));
$check('/var/log/error.log', $processor->path('error.log'), 'processor uses custom path');

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
