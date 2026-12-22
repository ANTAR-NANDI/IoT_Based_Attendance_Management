<?php

namespace App\Support;

class DesignationName
{
    public static function clean(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    public static function key(string $name): string
    {
        return mb_strtolower(self::clean($name), 'UTF-8');
    }
}
