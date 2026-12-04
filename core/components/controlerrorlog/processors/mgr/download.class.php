<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Describe an error log download for the connector to stream.
 *
 * The processor never sends headers or ends the request: it returns the same
 * response shape as every other processor.
 */
class controlErrorLogDownloadProcessor extends controlErrorLogProcessor
{
    public function checkPermissions()
    {
        return isset($this->modx->context->key) && $this->modx->context->key === 'mgr'
            && $this->canDownload();
    }

    /**
     * Shared by the manager connector route and the token-checked web route.
     *
     * @return bool
     */
    protected function canDownload()
    {
        return $this->permissionFor('error_log_view');
    }

    public function process()
    {
        $file = $this->resolveRequestedLog();
        if ($file === '' || !is_file($file)) {
            return $this->failure('Log file not found.');
        }

        return $this->success('', [
            'download' => true,
            'file' => $file,
            'headers' => celDownloadResponder::headersFor($file),
        ]);
    }
}

return 'controlErrorLogDownloadProcessor';
