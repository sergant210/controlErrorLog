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

if (!file_exists($_SERVER['DOCUMENT_ROOT'] . '/config.core.php')) {
    header("HTTP/1.1 500 Internal Server Error");
    exit('Server initialization error!');
}
define('MODX_API_MODE', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('web');
$modx->getService('error','error.modError', '', '');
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
