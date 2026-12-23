<?php

namespace App\Support;

class SetupReadOnly
{
    private const MODULES = [
        'departments', 'designations', 'sessions', 'batches',
        'department-sections', 'subject-sections', 'subject-groups',
        'subjects', 'roster.people', 'roster.locations',
    ];

    /** Adding and editing are permitted by role; deletion remains disabled. */
    public static function blocks(string $route): bool
    {
        foreach (self::MODULES as $module) {
            if ($route === $module.'.destroy') return true;
        }
        return false;
    }

    public static function isIndex(string $route): bool
    {
        foreach (self::MODULES as $module) if ($route === $module.'.index') return true;
        return false;
    }
}
