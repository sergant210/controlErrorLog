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
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', dirname($logFile))) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $parts[] = $part;
        }
        $relativeBase = implode('/', $parts);
        $logId = ltrim(str_replace('\\', '/', $logFile), '/');
        $files = [['id' => $logId, 'name' => basename($logId)]];
        $logDir = dirname($this->getLogFile());
        if (is_dir($logDir) && is_readable($logDir)) {
            try {
                foreach (new DirectoryIterator($logDir) as $fileInfo) {
                    if ($fileInfo->isFile() && $fileInfo->getExtension() === 'log' && $fileInfo->getFilename() !== basename($logId)) {
                        $relative = ($relativeBase === '' ? '' : $relativeBase . '/') . $fileInfo->getFilename();
                        $files[] = ['id' => $relative, 'name' => $fileInfo->getFilename()];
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
