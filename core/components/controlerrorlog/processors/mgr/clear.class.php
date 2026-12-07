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
            $isMain = $location->isMainPath($file);
            $allowDeletion = $this->modx->getOption('controlerrorlog.allow_copy_deletion', null, true);

            if ($allowDeletion && $isMain) {
                $mainPath = $location->mainPath();
                $isSymlink = @is_link($file);
                $isHardlink = false;
                if (!$isSymlink) {
                    $stat = @stat($file);
                    $isHardlink = $stat !== false && isset($stat['nlink']) && $stat['nlink'] > 1
                        && $this->isDifferentLogEntry($file, $mainPath);
                }
                if ($isSymlink || $isHardlink) {
                    // A distinct alias entry that resolves to the main log: remove
                    // only that entry, never truncate the main log content.
                    $isMain = false;
                }
            }

            if ($allowDeletion && !$isMain) {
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

    /**
     * True when paths refer to different directory entries (not just a case variant).
     *
     * @param string $file
     * @param string $mainPath
     * @return bool
     */
    protected function isDifferentLogEntry($file, $mainPath)
    {
        $left = str_replace('\\', '/', (string)$file);
        $right = str_replace('\\', '/', (string)$mainPath);
        if ($left === $right) {
            return false;
        }
        $caseInsensitive = (DIRECTORY_SEPARATOR === '\\' || PHP_OS === 'Darwin');
        if ($caseInsensitive) {
            return strtolower($left) !== strtolower($right);
        }

        return true;
    }
}

return 'controlErrorLogClearProcessor';
