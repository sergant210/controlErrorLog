<?php

/**
 * Get the MODX error log filename.
 *
 * @param modX $modx
 * @return string
 */
function celGetLogFilename($modx)
{
    return $modx->getOption('error_log_filename', null, 'error.log', true);
}

/**
 * Resolve the error log path, honoring the MODX "error_log_filepath" setting.
 *
 * Placeholders such as {core_path} are resolved by MODX itself when it builds
 * the configuration; by this point the setting is an absolute path.
 *
 * @param modX $modx
 * @param string $filename
 * @return string
 */
function celGetLogPath($modx, $filename = '')
{
    $path = (string)$modx->getOption(
        'error_log_filepath',
        null,
        $modx->getOption(xPDO::OPT_CACHE_PATH) . xPDOCacheManager::LOG_DIR,
        true
    );
    $filename = is_scalar($filename) ? (string)$filename : '';

    return rtrim($path, '/\\') . DIRECTORY_SEPARATOR . basename($filename);
}
