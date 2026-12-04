<?php

include_once dirname(__DIR__) . '/mgr/download.class.php';

/**
 * Public API route for a log download: the session token guards the request,
 * the shared mgr processor still owns the response and permission policy.
 */
class controlErrorLogWebDownloadProcessor extends controlErrorLogDownloadProcessor
{
    public function checkPermissions()
    {
        return $this->checkToken() && $this->canDownload();
    }
}

return 'controlErrorLogWebDownloadProcessor';
