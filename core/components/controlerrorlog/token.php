<?php

/**
 * Token validation shared by the public API entry point and web processors.
 */
class controlErrorLogTokenGuard
{
    /**
     * A request token must be a non-empty string. Arrays (token[]=1), null
     * and other scalars are rejected before they reach hash_equals().
     *
     * @param mixed $value
     * @return bool
     */
    public static function isRequestToken($value)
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
        if (!is_string($secret) || $secret === '' || !self::isRequestToken($candidate)) {
            return false;
        }

        return static::equals($secret, $candidate);
    }

    /**
     * @param string $known
     * @param string $user
     * @return bool
     */
    protected static function equals($known, $user)
    {
        return hash_equals($known, $user);
    }
}
