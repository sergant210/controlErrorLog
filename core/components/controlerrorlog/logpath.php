<?php

if (!function_exists('celGetLogTargetOptions')) {
    /**
     * Options of the active FILE log target, when it was set at runtime via setLogTarget().
     *
     * @param modX $modx
     * @return array
     */
    function celGetLogTargetOptions($modx)
    {
        if (!method_exists($modx, 'getLogTarget')) {
            return [];
        }
        $target = $modx->getLogTarget();
        if (!is_array($target) || !isset($target['target']) || $target['target'] !== 'FILE'
            || !isset($target['options']) || !is_array($target['options'])) {
            return [];
        }

        return $target['options'];
    }
}

if (!function_exists('celGetLogDir')) {
    /**
     * Directory containing the MODX error log, with a trailing separator.
     *
     * MODX normally resolves {core_path}-style placeholders when it builds the
     * configuration; they are resolved here too for setups where settings are
     * loaded without that step.
     *
     * @param modX $modx
     * @return string
     */
    function celGetLogDir($modx)
    {
        $default = $modx->getOption(xPDO::OPT_CACHE_PATH) . xPDOCacheManager::LOG_DIR;
        $options = celGetLogTargetOptions($modx);
        $path = isset($options['filepath']) ? $options['filepath'] : null;
        if (!is_scalar($path) || empty($path)) {
            $path = $modx->getOption('error_log_filepath', null, $default);
        }
        if (!is_scalar($path) || empty($path)) {
            $path = $default;
        }
        $path = preg_replace_callback('/\{([^}]+)\}/', function ($match) use ($modx) {
            $value = $modx->getOption($match[1]);

            return (is_scalar($value) && $value !== '') ? (string)$value : $match[0];
        }, (string)$path);

        return rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
    }
}

if (!function_exists('celGetLogFilename')) {
    /**
     * Filename of the MODX error log, relative to the log directory.
     *
     * MODX allows subdirectories here, so the value must not be reduced to basename().
     *
     * @param modX $modx
     * @return string
     */
    function celGetLogFilename($modx)
    {
        $options = celGetLogTargetOptions($modx);
        $filename = isset($options['filename']) ? $options['filename'] : null;
        if (!is_scalar($filename) || empty($filename)) {
            $filename = $modx->getOption('error_log_filename', null, 'error.log');
        }
        if (!is_scalar($filename) || empty($filename)) {
            return 'error.log';
        }

        return (string)$filename;
    }
}

if (!function_exists('celGetLogFile')) {
    /**
     * Full path for a trusted relative filename (from configuration or a generated copy name).
     *
     * @param modX $modx
     * @param string|null $filename
     * @return string
     */
    function celGetLogFile($modx, $filename = null)
    {
        $relative = $filename === null ? celGetLogFilename($modx) : $filename;
        $relative = is_scalar($relative) ? ltrim((string)$relative, '/\\') : '';

        return celGetLogDir($modx) . $relative;
    }
}

if (!function_exists('celGetLogPath')) {
    /**
     * Full path for an untrusted filename from a request: only its basename is honored.
     *
     * @param modX $modx
     * @param string $filename
     * @return string
     */
    function celGetLogPath($modx, $filename = '')
    {
        $filename = is_scalar($filename) ? (string)$filename : '';

        return celGetLogDir($modx) . basename($filename);
    }
}
