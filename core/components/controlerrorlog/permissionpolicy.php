<?php

/**
 * Single policy for permissions on the main log and on log copies.
 */
class controlErrorLogPermissionPolicy
{
    /** @var modX|null */
    protected $modx;
    /** @var celLogLocation|null */
    protected $location;

    /**
     * @param modX|null $modx
     */
    public function __construct($modx = null)
    {
        $this->modx = $modx;
    }

    /**
     * @return celLogLocation|null
     */
    protected function location()
    {
        if ($this->location === null && $this->modx !== null && function_exists('celGetLocation')) {
            $this->location = celGetLocation($this->modx);
        }

        return $this->location;
    }

    /**
     * @param string $file Resolved log file
     * @param string $mainFile Configured main log file
     * @param string $mainPermission
     * @param string $copyPermission
     * @return bool
     */
    public function can($file, $mainFile, $mainPermission, $copyPermission)
    {
        $location = $this->location();
        $isMain = $location !== null
            ? $location->samePath($file, $mainFile)
            : (is_string($file) && $file === $mainFile);

        return $this->modx->hasPermission($isMain ? $mainPermission : $copyPermission);
    }

    /**
     * @return bool
     */
    public function canView()
    {
        return $this->modx->hasPermission('error_log_view');
    }
}
