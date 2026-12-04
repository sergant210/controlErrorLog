<?php

/**
 * Locates the component bootstrap from the web entry points.
 */

if (!function_exists('celServerErrorResponse')) {
    function celServerErrorResponse()
    {
        header("HTTP/1.1 500 Internal Server Error");
        exit('Server initialization error!');
    }
}

if (!function_exists('celFindComponentBootstrap')) {
    /**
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
