<?php

/**
 * Standalone regression test for the shared MODX bootstrap (#43).
 *
 * Run: php tests/bootstrap-test.php
 */
require_once __DIR__ . '/checker.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/bootstrap.php';
require_once dirname(__DIR__) . '/assets/components/controlerrorlog/bootstrap-locator.php';

$check = celTestMakeChecker($failures);

$tmp = sys_get_temp_dir() . '/cel-bootstrap-test-' . getmypid();
$site = $tmp . '/var/www/site';
$entryPoints = [
    'cron' => $site . '/core/components/controlerrorlog/cron',
    'api' => $site . '/public/assets/components/controlerrorlog',
    'connector' => $site . '/public/assets/components/controlerrorlog',
];
$configFile = $site . '/config.core.php';
foreach ($entryPoints as $dir) {
    mkdir($dir, 0777, true);
}
file_put_contents($configFile, '<?php define("MODX_CORE_PATH", ' . var_export($site . '/core/', true) . ');');
$bootstrapFile = $site . '/core/components/controlerrorlog/bootstrap.php';
copy(dirname(__DIR__) . '/core/components/controlerrorlog/bootstrap.php', $bootstrapFile);

foreach ($entryPoints as $name => $dir) {
    $check($configFile, celFindModxConfig([$dir]), $name . ' finds config from a deeper site root');
}
$check($configFile, celFindModxConfig([$entryPoints['api'], $site . '/public']), 'config is found from multiple start dirs');
$check(null, celFindModxConfig([$tmp . '/missing']), 'missing start dir returns null');
$check(null, celFindModxConfig(['']), 'empty start dir returns null');
$check(true, is_file($configFile), 'config file is created at the site root');
$check($bootstrapFile, celFindComponentBootstrap($entryPoints['api']), 'web API finds bootstrap from a deeper site root');
$check($bootstrapFile, celFindComponentBootstrap($entryPoints['connector']), 'connector finds bootstrap from a deeper site root');

$runPhp = function ($script) {
    $process = proc_open(
        escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script),
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes
    );
    if (!is_resource($process)) {
        return '';
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return $stdout;
};

$foreignRoot = $tmp . '/foreign-root';
mkdir($foreignRoot, 0777, true);
file_put_contents($foreignRoot . '/config.core.php', '<?php define("MODX_CORE_PATH", ' . var_export($foreignRoot . '/core/', true) . ');');
$_SERVER['DOCUMENT_ROOT'] = $foreignRoot;
$check(
    [$entryPoints['connector'], $foreignRoot],
    celWebBootstrapStartDirs($entryPoints['connector']),
    'script directory is searched before DOCUMENT_ROOT'
);
$check(
    $configFile,
    celFindModxConfig(celWebBootstrapStartDirs($entryPoints['connector'])),
    'site config wins over a parent DOCUMENT_ROOT config'
);

$relocSite = $tmp . '/reloc-site';
$relocCore = $tmp . '/reloc-core';
$relocEntry = $relocSite . '/assets/components/controlerrorlog';
mkdir($relocEntry, 0777, true);
mkdir($relocCore . '/components/controlerrorlog', 0777, true);
$relocConfig = $relocSite . '/config.core.php';
file_put_contents($relocConfig, '<?php define("MODX_CORE_PATH", ' . var_export($relocCore . '/', true) . ');');
$relocBootstrap = $relocCore . '/components/controlerrorlog/bootstrap.php';
copy(dirname(__DIR__) . '/core/components/controlerrorlog/bootstrap.php', $relocBootstrap);
$check(null, celFindComponentBootstrap($relocEntry), 'ancestor walk misses a core outside the site root');
$check($relocConfig, celFindModxConfig([$relocEntry]), 'relocated core still finds config.core.php from the script directory');

$resolver = $tmp . '/resolve-relocated.php';
file_put_contents($resolver, '<?php
$_SERVER["DOCUMENT_ROOT"] = ' . var_export($relocSite, true) . ';
require ' . var_export(dirname(__DIR__) . '/assets/components/controlerrorlog/bootstrap-locator.php', true) . ';
$bootstrap = celResolveComponentBootstrap(' . var_export($relocEntry, true) . ');
echo $bootstrap === null ? "NULL" : $bootstrap;
');
$check($relocBootstrap, trim($runPhp($resolver)), 'relocated core resolves bootstrap through MODX_CORE_PATH');

$errorScript = $tmp . '/init-error.php';
file_put_contents($errorScript, '<?php
require ' . var_export(dirname(__DIR__) . '/assets/components/controlerrorlog/bootstrap-locator.php', true) . ';
celServerErrorResponse();
');
$check(
    ['success' => false, 'message' => 'Server initialization error!'],
    json_decode($runPhp($errorScript), true),
    'initialization error body is JSON'
);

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
