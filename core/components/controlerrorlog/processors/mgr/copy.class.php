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
        $base = $this->newName($this->getProperty('name', ''));
        $relative = $base;
        $newFile = $this->getLogFile($relative);
        $index = 1;
        while (file_exists($newFile)) {
            $relative = preg_replace('/\.log$/i', '_' . $index . '.log', $base);
            $newFile = $this->getLogFile($relative);
            $index++;
        }

        if (!copy($file, $newFile)) {
            return $this->failure("Error when copying the log file.");
        }

        $relative = ltrim(str_replace('\\', '/', $relative), '/');

        return $this->success('File "' . basename($newFile) . '" is created!', ['file' => $relative]);
    }

    /**
     * Cut a UTF-8 string to a byte limit without breaking a character.
     *
     * @param string $value
     * @param int $maxBytes
     * @return string
     */
    protected function cutBytes($value, $maxBytes)
    {
        $characters = preg_split('//u', (string)$value, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            return (string)$value;
        }
        $result = '';
        foreach ($characters as $character) {
            if (strlen($result) + strlen($character) > $maxBytes) {
                break;
            }
            $result .= $character;
        }

        return $result;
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

        return trim($this->cutBytes($description, 100), '_');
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
        if ($dir === '.' || strpos($dir, '..') !== false) {
            $dir = '';
        }
        $prefix = pathinfo($filename, PATHINFO_FILENAME);
        $name = "{$prefix}_{$timestamp}" . ($description === '' ? '' : '_' . $description) . '.log';
        if (strlen($name) > 240) {
            $name = rtrim($this->cutBytes(substr($name, 0, -4), 236), '_') . '.log';
        }

        return ($dir === '' ? '' : $dir . '/') . $name;
    }
}

return 'controlErrorLogCopyProcessor';
