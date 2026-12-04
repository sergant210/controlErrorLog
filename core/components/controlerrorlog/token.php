<?php

if (!function_exists('celCreateSessionToken')) {
    /**
     * @return string Cryptographically strong session token.
     */
    function celCreateSessionToken()
    {
        return bin2hex(random_bytes(32));
    }
}

/**
 * Token validation shared by the public API entry point and web processors.
 */
class controlErrorLogTokenGuard
{
    /**
     * A token must be a non-empty string. Arrays, null and empty values are rejected.
     *
     * @param mixed $value
     * @return bool
     */
    public static function isToken($value)
    {
        return is_string($value) && $value !== '';
    }

    /**
     * Compare a request token with the session token in constant time.
     * The session token is the known string, so it goes first.
     *
     * @param mixed $secret Session token
     * @param mixed $candidate Token received from the request
     * @return bool
     */
    public static function matches($secret, $candidate)
    {
        if (!self::isToken($secret) || !self::isToken($candidate)) {
            return false;
        }

        return static::compare($secret, $candidate);
    }

    /**
     * Comparison boundary; tests override it to assert argument order.
     *
     * @param string $known
     * @param string $user
     * @return bool
     */
    protected static function compare($known, $user)
    {
        return \hash_equals($known, $user);
    }
}
