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
    celServerErrorResponse();
}
require_once $bootstrap;

try {
    $modx = celBootstrapModx(celWebBootstrapStartDirs(__DIR__));
} catch (RuntimeException $e) {
    celApiRespond(500, ['success' => false, 'message' => 'Server initialization error!']);
}
$modx->lexicon->load('core:default');

$corePath = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/');
require_once $corePath . 'token.php';
require_once $corePath . 'downloadresponder.php';

$token = isset($_POST['token']) ? $_POST['token'] : null;
$secret = isset($_SESSION['controlerrorlog']['token']) ? $_SESSION['controlerrorlog']['token'] : null;
if (!controlErrorLogTokenGuard::isToken($token)
    || !controlErrorLogTokenGuard::matches($secret, $token)) {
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
    case 'web/download':
        /** @var modProcessorResponse $result */
        $result = $modx->runProcessor('web/download', $_POST, ['processors_path' => $path]);
        if ($result->isError()) {
            celApiRespond(403, $result->response);
        }
        $object = isset($result->response['object']) && is_array($result->response['object'])
            ? $result->response['object']
            : [];
        if (empty($object['download']) || empty($object['file'])
            || !is_string($object['file']) || !is_file($object['file'])
            || !(new celDownloadResponder())->send($object)) {
            celApiRespond(500, ['success' => false, 'message' => 'Log file not found!']);
        }
        exit;
    default:
        include MODX_CORE_PATH . 'model/modx/modprocessor.class.php';
        $result = new modProcessorResponse($modx, ['success' => false, 'message' => 'Request error!']);
}

$response = $result->response;
unset($response['total'], $response['errors']);
celApiRespond($result->isError() ? 403 : 0, $response);
