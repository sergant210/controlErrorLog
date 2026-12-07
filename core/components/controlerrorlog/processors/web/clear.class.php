<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Clear the error log
 *
 * @package modx
 * @subpackage processors.system.errorlog
 */
class controlErrorLogWebClearProcessor extends controlErrorLogProcessor
{
    public function checkPermissions()
    {
        return $this->canView() && $this->checkToken();
    }

    public function process()
    {
        $this->setProperty('file', $this->getLogFilename());
        $path = dirname(__DIR__) . '/';
        /** @var modProcessorResponse $response */
        $response = $this->modx->runProcessor('mgr/clear', $this->getProperties(), ['processors_path' => $path]);
        if ($response->isError()) {
            return $response->response;
        }

        $object = isset($response->response['object']) && is_array($response->response['object'])
            ? $response->response['object']
            : [];
        $object['messages_count'] = 0;
        unset($object['isDeleted']);
        $response->response['object'] = $object;

        return $response->response;
    }
}

return 'controlErrorLogWebClearProcessor';
