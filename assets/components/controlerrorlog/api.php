<?php

require_once dirname(__DIR__, 3) . '/core/components/controlerrorlog/token.php';

/**
 * Return an API error as JSON with the given HTTP status.
 *
 * @param int $status
 * @param string $message
 */
function celApiError($status, $message)
{
    header($status === 403 ? 'HTTP/1.1 403 Forbidden' : 'HTTP/1.1 500 Internal Server Error');
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode(['success' => false, 'message' => $message]));
}

$action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
$token = isset($_POST['token']) ? $_POST['token'] : null;
if ($action === '' || !controlErrorLogTokenGuard::isRequestToken($token)) {
    celApiError(403, 'Access denied');
}

if (!file_exists($_SERVER['DOCUMENT_ROOT'] . '/config.core.php')) {
    celApiError(500, 'Server initialization error!');
}
define('MODX_API_MODE', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('web');
$modx->getService('error','error.modError', '', '');
$modx->lexicon->load('core:default');

$path = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/') . 'processors/';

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

if ($result->isError()) {
    header("HTTP/1.1 403 Forbidden");
}
unset($response['total'], $response['errors']);

@session_write_close();
exit(json_encode($response));