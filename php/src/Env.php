<?php

namespace OnlineWebDirectory\Site;

/**
 * Reads a setting from the environment, wherever the host puts it.
 */
class Env
{
    public static function get(string $name): string
    {
        $value = getenv($name);
        if (!is_string($value) || $value === '') {
            $value = isset($_ENV[$name]) ? $_ENV[$name] : (isset($_SERVER[$name]) ? $_SERVER[$name] : '');
        }
        return is_string($value) ? trim($value) : '';
    }
}
