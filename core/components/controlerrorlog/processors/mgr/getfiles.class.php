<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Grab and output the error log
 */
class celSystemErrorLogGetFilesProcessor extends controlErrorLogProcessor
{
    public function checkPermissions()
    {
        return $this->modx->hasPermission('error_log_view');
    }

    public function process()
    {
        $location = celGetLocation($this->modx);
        $logPath = $location->mainPath();
        if (!file_exists($logPath)) {
            $this->modx->getCacheManager();
            $this->modx->cacheManager->writeFile($logPath, '');
        }

        return $this->outputArray($location->listFiles());
    }
}

return 'celSystemErrorLogGetFilesProcessor';
