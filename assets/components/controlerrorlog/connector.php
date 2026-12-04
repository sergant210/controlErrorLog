<?php

require_once __DIR__ . '/bootstrap-locator.php';
$bootstrap = celFindComponentBootstrap(__DIR__);
if ($bootstrap === null) {
    celServerErrorResponse();
}
require_once $bootstrap;

$startDirs = [];
if (!empty($_SERVER['DOCUMENT_ROOT'])) {
    $startDirs[] = $_SERVER['DOCUMENT_ROOT'];
}
$startDirs[] = __DIR__;
$config = celFindModxConfig($startDirs);
if ($config === null) {
    celServerErrorResponse();
}
// The MODX connector owns the $modx lifecycle, so only config discovery is
// shared with bootstrap.php here; do not create a second modX instance.
require_once $config;
require_once MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
require_once MODX_CONNECTORS_PATH . 'index.php';

// handle request
/** @var modX $modx*/
$path = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/') . 'processors/';
$modx->request->handleRequest(array(
	'processors_path' => $path,
	'location' => '',
));
