<?php

/**
 * Base controlErrorLog processor
 */
require_once dirname(__DIR__) . '/logpath.php';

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

    protected function getLogPath($filename = '')
    {
        return celGetLogPath($this->modx, $filename);
    }
}

return 'controlErrorLogProcessor';