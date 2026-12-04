<?php

/**
 * Standalone regression test for token validation (#40).
 *
 * Run: php tests/token-test.php
 */

namespace controlErrorLog {
    class HashSpy
    {
        public static $arguments = [];
    }

    /**
     * Spy at the hash_equals() boundary: the namespaced function is preferred
     * over the global one by TokenGuard::matches().
     */
    function hash_equals($known, $user)
    {
        HashSpy::$arguments = [$known, $user];

        return $known === $user;
    }
}

namespace {
    use controlErrorLog\HashSpy;
    use controlErrorLog\TokenGuard;

    require_once dirname(__DIR__) . '/core/components/controlerrorlog/token.php';

    $failures = 0;
    $check = function ($expected, $actual, $label) use (&$failures) {
        if ($expected !== $actual) {
            $failures++;
            echo "not ok - {$label}\n";
            echo '  expected: ' . var_export($expected, true) . "\n";
            echo '  actual:   ' . var_export($actual, true) . "\n";
        } else {
            echo "ok - {$label}\n";
        }
    };

    $check('server-secret', TokenGuard::normalize('server-secret'), 'normalize keeps a non-empty string');
    $check(null, TokenGuard::normalize(['1']), 'normalize rejects an array token');
    $check(null, TokenGuard::normalize(null), 'normalize rejects a missing token');
    $check(null, TokenGuard::normalize(''), 'normalize rejects an empty token');
    $check('0', TokenGuard::normalize(0), 'normalize coerces a numeric token');
    $check('1', TokenGuard::normalize(true), 'normalize coerces a boolean token');
    $check(null, TokenGuard::normalize(false), 'normalize rejects false as empty');

    $check(true, TokenGuard::matches('server-secret', 'server-secret'), 'guard accepts a matching token');
    $check(false, TokenGuard::matches('server-secret', 'wrong'), 'guard rejects a wrong token');
    $check(false, TokenGuard::matches('server-secret', ['1']), 'guard rejects an array token');
    $check(false, TokenGuard::matches('server-secret', null), 'guard rejects a missing token');
    $check(false, TokenGuard::matches('server-secret', ''), 'guard rejects an empty token');
    $check(false, TokenGuard::matches(null, 'server-secret'), 'guard rejects a missing session token');
    $check(false, TokenGuard::matches(['1'], 'server-secret'), 'guard rejects a non-string session token');
    $check(false, TokenGuard::matches('', 'server-secret'), 'guard rejects an empty session token');

    HashSpy::$arguments = [];
    TokenGuard::matches('known-secret', 'user-token');
    $check(['known-secret', 'user-token'], HashSpy::$arguments, 'session token is passed as the known string');

    $check(true, \hash_equals('known-secret', 'known-secret'), 'global hash_equals is still available');

    echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
    exit($failures ? 1 : 0);
}
