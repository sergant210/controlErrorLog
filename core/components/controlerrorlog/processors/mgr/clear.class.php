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

    public function checkPermissions()
    {
        return $this->permissionFor('error_log_erase', 'error_copy_erase');
    }

    public function process()
    {
        $file = $this->resolveRequestedLog();
        if ($file === '') {
            return $this->failure('Log file not found.');
        }
        $content = '';
        $isDeleted = false;

        if (file_exists($file)) {
            $location = celGetLocation($this->modx);
            if ($this->modx->getOption('controlerrorlog.allow_copy_deletion', null, true)
                && !$location->isMainPath($file)) {
                $success = unlink($file);
                $isDeleted = true;
            } else {
                $success = file_put_contents($file, $content);
                if ($this->isCacheEnabled()) {
                    $this->modx->getCacheManager()->delete(self::CACHE_KEY);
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
