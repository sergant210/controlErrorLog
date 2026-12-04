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
        $logFile = $this->getLogFilename();
        $logPath = $this->getLogFile();
        if (!file_exists($logPath)) {
            $this->modx->getCacheManager();
            $this->modx->cacheManager->writeFile($logPath, '');
        }
        $files = [['id' => $logFile, 'name' => basename($logFile)]];
        $logDir = dirname($this->getLogFile());
        if (is_dir($logDir) && is_readable($logDir)) {
            try {
                foreach (new DirectoryIterator($logDir) as $fileInfo) {
                    if ($fileInfo->isFile() && $fileInfo->getExtension() === 'log' && $fileInfo->getFilename() !== basename($logFile)) {
                        $files[] = ['id' => $fileInfo->getFilename(), 'name' => $fileInfo->getFilename()];
                    }
                }
            } catch (UnexpectedValueException $e) {
                // The directory exists but cannot be traversed: return the main log only.
            }
        }
        return $this->outputArray($files);
    }
}

return 'celSystemErrorLogGetFilesProcessor';
