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
