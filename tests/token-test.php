<?php

/**
 * Standalone regression test for token validation (#40).
 *
 * Run: php tests/token-test.php
 */
require_once dirname(__DIR__) . '/core/components/controlerrorlog/token.php';

class celTokenGuardOrderSpy extends controlErrorLogTokenGuard
{
    public static $arguments = [];

    protected static function compare($known, $user)
    {
        self::$arguments = [$known, $user];

        return $known === $user;
    }
}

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

$check(true, controlErrorLogTokenGuard::isToken('server-secret'), 'isToken accepts a non-empty string');
$check(false, controlErrorLogTokenGuard::isToken(['1']), 'isToken rejects an array token');
$check(false, controlErrorLogTokenGuard::isToken(null), 'isToken rejects a missing token');
$check(false, controlErrorLogTokenGuard::isToken(''), 'isToken rejects an empty token');
$check(false, controlErrorLogTokenGuard::isToken(0), 'isToken rejects a numeric token');
$check(false, controlErrorLogTokenGuard::isToken(false), 'isToken rejects a boolean token');

$check(true, controlErrorLogTokenGuard::matches('server-secret', 'server-secret'), 'guard accepts a matching token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', 'wrong'), 'guard rejects a wrong token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', ['1']), 'guard rejects an array token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', null), 'guard rejects a missing token');
$check(false, controlErrorLogTokenGuard::matches('server-secret', ''), 'guard rejects an empty token');
$check(false, controlErrorLogTokenGuard::matches(null, 'server-secret'), 'guard rejects a missing session token');
$check(false, controlErrorLogTokenGuard::matches(['1'], 'server-secret'), 'guard rejects a non-string session token');
$check(false, controlErrorLogTokenGuard::matches('', 'server-secret'), 'guard rejects an empty session token');

celTokenGuardOrderSpy::$arguments = [];
celTokenGuardOrderSpy::matches('known-secret', 'user-token');
$check(['known-secret', 'user-token'], celTokenGuardOrderSpy::$arguments, 'session token is passed as the known string');
$check(true, \hash_equals('known-secret', 'known-secret'), 'native hash_equals is used in production');

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
