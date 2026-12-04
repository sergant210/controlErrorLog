<?php

/**
 * Base controlErrorLog processor
 */
include_once dirname(__DIR__) . '/logpath.php';
include_once dirname(__DIR__) . '/token.php';

abstract class controlErrorLogProcessor extends modProcessor
{
    const CACHE_KEY = 'errorlog';

    protected function checkToken()
    {
        $secret = isset($_SESSION['controlerrorlog']['token']) ? $_SESSION['controlerrorlog']['token'] : null;

        return $this->tokenMatches($secret, $this->getProperty('token'));
    }

    /**
     * @param mixed $secret
     * @param mixed $candidate
     * @return bool
     */
    protected function tokenMatches($secret, $candidate)
    {
        return controlErrorLogTokenGuard::matches($secret, $candidate);
    }

    /**
     * @return bool
     */
    protected function isCacheEnabled()
    {
        return (bool)$this->modx->getOption('controlerrorlog.cache_table', null, false);
    }

    /**
     * Cache manager accessor; subclasses can inject a test double here.
     *
     * @return mixed
     */
    protected function getCacheManager()
    {
        return $this->modx->getCacheManager();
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
        return celGetLocation($this->modx)->isSafeRelative($name);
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
        return celGetLocation($this->modx)->resolve($file);
    }
}

return 'controlErrorLogProcessor';