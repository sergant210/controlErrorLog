<?php

/**
 * Return an API response as JSON with the given HTTP status.
 *
 * @param int $status
 * @param array $response
 */
function celApiRespond($status, array $response)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    @session_write_close();
    exit(json_encode($response));
}

$action = isset($_POST['action']) && is_string($_POST['action']) && $_POST['action'] !== '' ? $_POST['action'] : '';
if ($action === '') {
    celApiRespond(403, ['success' => false, 'message' => 'Access denied']);
}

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

$token = \controlErrorLog\TokenGuard::normalize(isset($_POST['token']) ? $_POST['token'] : null);
if ($token === null) {
    celApiRespond(403, ['success' => false, 'message' => 'Access denied']);
}
$_POST['token'] = $token;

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
celApiRespond($result->isError() ? 403 : 200, $response);
