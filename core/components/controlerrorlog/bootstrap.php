<?php

/**
 * Shared MODX bootstrap for all controlErrorLog entry points.
 *
 * The file has no side effects on include, so it can be unit-tested without MODX.
 */

if (!function_exists('celFindModxConfig')) {
    /**
     * Find config.core.php by walking upwards from each start directory.
     *
     * @param array $startDirs
     * @return string|null
     */
    function celFindModxConfig(array $startDirs)
    {
        $checked = [];
        foreach ($startDirs as $startDir) {
            if (!is_string($startDir) || $startDir === '') {
                continue;
            }
            $dir = rtrim($startDir, '/\\');
            while ($dir !== '' && !isset($checked[$dir])) {
                $checked[$dir] = true;
                $candidate = $dir . '/config.core.php';
                if (is_file($candidate)) {
                    return $candidate;
                }
                $parent = dirname($dir);
                if ($parent === $dir) {
                    break;
                }
                $dir = $parent;
            }
        }

        return null;
    }
}

if (!function_exists('celBootstrapModx')) {
    /**
     * @param array $startDirs
     * @return modX
     * @throws RuntimeException When config.core.php cannot be found
     */
    function celBootstrapModx(array $startDirs)
    {
        $config = celFindModxConfig($startDirs);
        if ($config === null) {
            throw new RuntimeException('MODX configuration (config.core.php) not found.');
        }
        if (!defined('MODX_API_MODE')) {
            define('MODX_API_MODE', true);
        }
        require_once $config;
        require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

        $modx = new modX();
        $modx->initialize('web');
        $modx->getService('error', 'error.modError', '', '');

        return $modx;
    }
}
