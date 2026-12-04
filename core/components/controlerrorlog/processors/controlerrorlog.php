<?php

/**
 * Base controlErrorLog processor
 */
include_once dirname(__DIR__) . '/logpath.php';
include_once dirname(__DIR__) . '/token.php';
include_once dirname(__DIR__) . '/permissionpolicy.php';
include_once dirname(__DIR__) . '/downloadresponder.php';

abstract class controlErrorLogProcessor extends modProcessor
{
    const CACHE_KEY = 'errorlog';

    /** @var string|null */
    protected $requestedLog;
    /** @var controlErrorLogPermissionPolicy|null */
    protected $policy;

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
     * Resolve the requested log once and share it between permissions and process().
     *
     * @return string
     */
    protected function resolveRequestedLog()
    {
        if ($this->requestedLog === null) {
            $this->requestedLog = $this->getRequestedLogFile($this->getProperty('file', $this->getLogFilename()));
        }

        return $this->requestedLog;
    }

    /**
     * @return controlErrorLogPermissionPolicy
     */
    protected function policy()
    {
        if ($this->policy === null) {
            $this->policy = new controlErrorLogPermissionPolicy($this->modx);
        }

        return $this->policy;
    }

    /**
     * @param string $mainPermission
     * @param string|null $copyPermission
     * @return bool
     */
    protected function permissionFor($mainPermission, $copyPermission = null)
    {
        if ($copyPermission === null) {
            $copyPermission = $mainPermission;
        }

        return $this->policy()->can(
            $this->resolveRequestedLog(),
            $this->getLogFile(),
            $mainPermission,
            $copyPermission
        );
    }

    /**
     * @return bool
     */
    protected function canView()
    {
        return $this->policy()->canView();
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