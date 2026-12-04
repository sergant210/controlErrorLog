<?php

/**
 * Return an API response as JSON. A zero status leaves the default HTTP code.
 *
 * @param int $status
 * @param array $response
 */
function celApiRespond($status, array $response)
{
    if ($status > 0) {
        http_response_code($status);
    }
    header('Content-Type: application/json; charset=utf-8');
    @session_write_close();
    exit(json_encode($response));
}

if (empty($_POST['action'])) {
    header("HTTP/1.1 403 Forbidden");
    exit('Access denied');
}
$action = $_POST['action'];

require_once __DIR__ . '/bootstrap-locator.php';
$bootstrap = celFindComponentBootstrap(__DIR__);
if ($bootstrap === null) {
    header("HTTP/1.1 500 Internal Server Error");
    exit('Server initialization error!');
}
require_once $bootstrap;

try {
    $startDirs = [];
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $startDirs[] = $_SERVER['DOCUMENT_ROOT'];
    }
    $startDirs[] = __DIR__;
    $modx = celBootstrapModx($startDirs);
} catch (RuntimeException $e) {
    celApiRespond(500, ['success' => false, 'message' => 'Server initialization error!']);
}
$modx->lexicon->load('core:default');

$corePath = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/');
require_once $corePath . 'token.php';

$token = isset($_POST['token']) ? $_POST['token'] : null;
if (!controlErrorLogTokenGuard::isToken($token)) {
    celApiRespond(403, ['success' => false, 'message' => 'Access denied']);
}

$path = $corePath . 'processors/';

switch ($action) {
    case 'web/get':
        /** @var modProcessorResponse $result */
        $result = $modx->runProcessor('web/get', $_POST, ['processors_path' => $path]);
        break;
    case 'web/clear':
        /** @var modProcessorResponse $result */
        $result = $modx->runProcessor('web/clear', $_POST, ['processors_path' => $path]);
        break;
    default:
        include MODX_CORE_PATH . 'model/modx/modprocessor.class.php';
        $result = new modProcessorResponse($modx, ['success' => false, 'message' => 'Request error!']);
}

$response = $result->response;
unset($response['total'], $response['errors']);
celApiRespond($result->isError() ? 403 : 0, $response);
