<?php

require_once __DIR__ . '/bootstrap-locator.php';
$bootstrap = celFindComponentBootstrap(__DIR__);
if ($bootstrap === null) {
    header("HTTP/1.1 500 Internal Server Error");
    exit('Server initialization error!');
}
require_once $bootstrap;

$startDirs = [];
if (!empty($_SERVER['DOCUMENT_ROOT'])) {
    $startDirs[] = $_SERVER['DOCUMENT_ROOT'];
}
$startDirs[] = __DIR__;
$config = celFindModxConfig($startDirs);
if ($config === null) {
    header("HTTP/1.1 500 Internal Server Error");
    exit('Server initialization error!');
}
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
