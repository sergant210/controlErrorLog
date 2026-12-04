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
        $relative = $this->newName($this->getProperty('name', ''));
        $newFile = $this->getLogFile($relative);
        $index = 1;
        while (file_exists($newFile)) {
            $relative = preg_replace('/\.log$/i', '_' . $index . '.log', $relative);
            $newFile = $this->getLogFile($relative);
            $index++;
        }

        if (!copy($file, $newFile)) {
            return $this->failure("Error when copying the log file.");
        }

        return $this->success('File "' . basename($newFile) . '" is created!', ['file' => basename($newFile)]);
    }

    /**
     * Make a safe filename suffix from the user-provided description.
     *
     * @param mixed $description
     * @return string
     */
    protected function cleanDescription($description)
    {
        if (!is_scalar($description)) {
            return '';
        }
        $description = trim((string)$description);
        if ($description === '') {
            return '';
        }
        $description = preg_replace('/[^\p{L}\p{N} _-]+/u', '_', $description);
        if ($description === null) {
            return '';
        }
        $description = preg_replace('/[\s_]+/u', '_', $description);
        $description = trim($description, '_');
        if ($description === '') {
            return '';
        }

        return function_exists('mb_substr') ? mb_substr($description, 0, 80) : substr($description, 0, 80);
    }

    /**
     * @param mixed $description
     * @return string
     */
    public function newName($description = '')
    {
        $timestamp = date('dmY_His');
        $description = $this->cleanDescription($description);
        $filename = $this->getLogFilename();
        $dir = dirname($filename);
        $prefix = pathinfo($filename, PATHINFO_FILENAME);
        $name = "{$prefix}_{$timestamp}" . ($description === '' ? '' : '_' . $description) . '.log';

        return ($dir === '.' ? '' : $dir . '/') . $name;
    }
}

return 'controlErrorLogCopyProcessor';
