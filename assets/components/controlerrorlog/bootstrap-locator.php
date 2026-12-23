<?php

/**
 * Locates the component bootstrap from the web entry points.
 */

if (!function_exists('celWebBootstrapStartDirs')) {
    /**
     * Script directory first so a parent DOCUMENT_ROOT cannot boot another site.
     *
     * @param string $dir
     * @return array
     */
    function celWebBootstrapStartDirs($dir)
    {
        $dirs = [];
        if (is_string($dir) && $dir !== '') {
            $dirs[] = $dir;
        }
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $dirs[] = $_SERVER['DOCUMENT_ROOT'];
        }

        return $dirs;
    }
}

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

if (!function_exists('celServerErrorResponse')) {
    function celServerErrorResponse()
    {
        header('HTTP/1.1 500 Internal Server Error');
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode([
            'success' => false,
            'message' => 'Server initialization error!',
        ]));
    }
}

if (!function_exists('celFindComponentBootstrap')) {
    /**
     * Walk ancestors for a core directory next to the site root.
     *
     * Relocated cores are resolved through config.core.php instead.
     *
     * @param string $startDir
     * @return string|null
     */
    function celFindComponentBootstrap($startDir)
    {
        if (!is_string($startDir) || $startDir === '') {
            return null;
        }
        $dir = rtrim($startDir, '/\\');
        while (true) {
            $candidate = $dir . '/core/components/controlerrorlog/bootstrap.php';
            if (is_file($candidate)) {
                return $candidate;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                return null;
            }
            $dir = $parent;
        }
    }
}

if (!function_exists('celResolveComponentBootstrap')) {
    /**
     * Load config.core.php and return bootstrap.php under MODX_CORE_PATH.
     *
     * @param string $startDir
     * @return string|null
     */
    function celResolveComponentBootstrap($startDir)
    {
        $config = celFindModxConfig(celWebBootstrapStartDirs($startDir));
        if ($config === null) {
            return null;
        }
        require_once $config;
        if (!defined('MODX_CORE_PATH')) {
            return null;
        }
        $bootstrap = rtrim(MODX_CORE_PATH, '/\\') . '/components/controlerrorlog/bootstrap.php';

        return is_file($bootstrap) ? $bootstrap : null;
    }
}

if (!function_exists('celLoadWebBootstrap')) {
    /**
     * @param string $startDir
     * @return string|false config.core.php path, or false on failure
     */
    function celLoadWebBootstrap($startDir)
    {
        $bootstrap = celResolveComponentBootstrap($startDir);
        if ($bootstrap === null) {
            return false;
        }
        require_once $bootstrap;
        $config = celFindModxConfig(celWebBootstrapStartDirs($startDir));

        return $config !== null ? $config : false;
    }
}
