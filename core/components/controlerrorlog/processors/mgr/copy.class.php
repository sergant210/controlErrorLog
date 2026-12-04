<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Grab and output the error log
 */
class controlErrorLogCopyProcessor extends controlErrorLogProcessor
{
    public function checkPermissions()
    {
        return $this->modx->hasPermission('error_log_copy');
    }

    public function process()
    {
        $file = $this->getLogFile();
        $newFile = $this->getLogFile($this->newName());

        if (!copy($file, $newFile)) {
            return $this->failure("Error when copying the log file.");
        }

        return $this->success('File "' . basename($newFile) . '" is created!', ['file' => basename($newFile)]);
    }

    public function newName()
    {
        $timestamp = date('dmY_His');
        $filename = $this->getLogFilename();
        $dir = dirname($filename);
        $prefix = pathinfo($filename, PATHINFO_FILENAME);
        $name = "{$prefix}_{$timestamp}.log";

        return ($dir === '.' ? '' : $dir . '/') . $name;
    }
}

return 'controlErrorLogCopyProcessor';