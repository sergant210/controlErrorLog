<?php

/**
 * Base controlErrorLog processor
 */
include_once dirname(__DIR__) . '/logpath.php';

abstract class controlErrorLogProcessor extends modProcessor
{
    protected function checkToken()
    {
        $token = $this->getProperty('token');

        return isset($_SESSION['controlerrorlog']['token']) && hash_equals($token, $_SESSION['controlerrorlog']['token']);
    }

    protected function getLogFilename()
    {
        return celGetLogFilename($this->modx);
    }

    protected function getLogFile($filename = null)
    {
        return celGetLogFile($this->modx, $filename);
    }

    protected function getLogPath($filename = '')
    {
        return celGetLogPath($this->modx, $filename);
    }

    /**
     * Check that a request value is a safe relative path inside the log directory.
     *
     * @param mixed $name
     * @return bool
     */
    protected function isSafeRelativeLogName($name)
    {
        if (!is_scalar($name)) {
            return false;
        }
        $name = str_replace('\\', '/', (string)$name);
        if ($name === '' || $name[0] === '/' || strpos($name, "\0") !== false) {
            return false;
        }
        foreach (explode('/', $name) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve a filename received from a request. The configured main log name
     * and safe relative paths (e.g. copies in a subdirectory) are trusted;
     * everything else is reduced to its basename.
     *
     * @param string $file
     * @return string
     */
    protected function getRequestedLogFile($file)
    {
        $file = is_scalar($file) ? (string)$file : '';
        if ($file === $this->getLogFilename() || $this->isSafeRelativeLogName($file)) {
            return $this->getLogFile($file);
        }

        return $this->getLogPath(basename($file));
    }
}

return 'controlErrorLogProcessor';