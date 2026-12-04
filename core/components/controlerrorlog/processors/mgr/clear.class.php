<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Clear the error log
 *
 * @package modx
 * @subpackage processors.system.errorlog
 */
class controlErrorLogClearProcessor extends controlErrorLogProcessor
{

    public function checkPermissions($permission = 'error_log_erase')
    {
        $requested = $this->getRequestedLogFile($this->getProperty('file', $this->getLogFilename()));
        if ($requested !== $this->getLogFile()) {
            $permission = 'error_copy_erase';
        }
        return $this->modx->hasPermission($permission);
    }

    public function process()
    {
        $file = $this->getRequestedLogFile($this->getProperty('file', $this->getLogFilename()));
        $content = '';
        $isDeleted = false;

        if (file_exists($file)) {
            if ($this->modx->getOption('controlerrorlog.allow_copy_deletion', null, true)
                && $file !== celGetLocation($this->modx)->mainPath()) {
                $success = unlink($file);
                $isDeleted = true;
            } else {
                $success = file_put_contents($file, $content);
                if ($this->modx->getOption('controlerrorlog.cache_table', null, false)) {
                    $this->modx->getCacheManager()->delete('errorlog');
                }
            }
            if ($success === false) {
                return $this->failure('Error on deleting/clearing the file.');
            }
        }

        $response = [
            'name' => basename($file),
            'log' => $content,
            'tooLarge' => false,
            'empty' => true,
            'isDeleted' => $isDeleted,
            'size' => '0Kb',
        ];
        return $this->success('', $response);
    }
}

return 'controlErrorLogClearProcessor';
