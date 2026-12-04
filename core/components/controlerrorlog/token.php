<?php

namespace controlErrorLog;

/**
 * Token validation shared by the public API entry point and web processors.
 */
class TokenGuard
{
    /**
     * Normalize a token received from a request to a non-empty string.
     * Non-scalar values and empty strings are rejected.
     *
     * @param mixed $value
     * @return string|null
     */
    public static function normalize($value)
    {
        if (self::isNonEmptyString($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        if ($value === true) {
            return '1';
        }

        return null;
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
        if (!self::isNonEmptyString($secret)) {
            return false;
        }
        $candidate = self::normalize($candidate);
        if ($candidate === null) {
            return false;
        }

        // Unqualified call: controlErrorLog\hash_equals() in tests, global in production.
        return hash_equals($secret, $candidate);
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private static function isNonEmptyString($value)
    {
        return is_string($value) && $value !== '';
    }
}
