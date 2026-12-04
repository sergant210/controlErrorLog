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
        $location = celGetLocation($this->modx);
        $file = $location->mainPath();
        $base = $this->newName($this->getProperty('name', ''));
        $relative = $base;
        $newFile = $location->fullPath($relative);
        $handle = false;
        $index = 0;
        while ($handle === false) {
            $directory = dirname($newFile);
            if (!is_dir($directory) && !@mkdir($directory, 0777, true)) {
                return $this->failure("Error when copying the log file.");
            }
            $handle = @fopen($newFile, 'x');
            if ($handle === false) {
                $index++;
                if ($index > 1000) {
                    return $this->failure("Error when copying the log file.");
                }
                $relative = preg_replace('/\.log$/i', '_' . $index . '.log', $base);
                $newFile = $location->fullPath($relative);
            }
        }
        $input = @fopen($file, 'rb');
        if ($input === false || stream_copy_to_stream($input, $handle) === false) {
            if ($input !== false) {
                fclose($input);
            }
            fclose($handle);
            @unlink($newFile);

            return $this->failure("Error when copying the log file.");
        }
        fclose($input);
        fclose($handle);

        $relative = $location->relativeName($newFile);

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
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', dirname($filename))) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $parts[] = $part;
        }
        $dir = implode('/', $parts);
        $prefix = pathinfo($filename, PATHINFO_FILENAME);
        $name = "{$prefix}_{$timestamp}" . ($description === '' ? '' : '_' . $description) . '.log';
        if (strlen($name) > 240) {
            $name = rtrim($this->cutBytes(substr($name, 0, -4), 236), '_') . '.log';
        }

        return ($dir === '' ? '' : $dir . '/') . $name;
    }
}

return 'controlErrorLogCopyProcessor';
