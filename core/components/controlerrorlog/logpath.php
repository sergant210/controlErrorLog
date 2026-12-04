<?php

/**
 * Resolve the error log path, honoring the MODX "error_log_filepath" setting.
 *
 * @param modX $modx
 * @param string $filename
 * @return string
 */
function celGetLogPath($modx, $filename = '')
{
    $path = $modx->getOption(
        'error_log_filepath',
        null,
        $modx->getOption(xPDO::OPT_CACHE_PATH) . xPDOCacheManager::LOG_DIR,
        true
    );

    return rtrim($path, '/\\') . DIRECTORY_SEPARATOR . basename($filename);
}
