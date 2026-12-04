<?php

/**
 * Shared assertion helper for the standalone tests.
 *
 * This file declares no MODX classes, so tests can use it without loading
 * fake global modX/xPDO stubs.
 */

if (!function_exists('celTestMakeChecker')) {
    /**
     * @param int $failures
     * @return callable
     */
    function celTestMakeChecker(&$failures)
    {
        $failures = 0;

        return function ($expected, $actual, $label) use (&$failures) {
            if ($expected !== $actual) {
                $failures++;
                echo "not ok - {$label}\n";
                echo '  expected: ' . var_export($expected, true) . "\n";
                echo '  actual:   ' . var_export($actual, true) . "\n";
            } else {
                echo "ok - {$label}\n";
            }
        };
    }
}
