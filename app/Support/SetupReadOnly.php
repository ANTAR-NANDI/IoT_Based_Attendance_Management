<?php

namespace App\Support;

class SetupReadOnly
{
    private const MODULES = [
        'departments', 'designations', 'sessions', 'batches',
        'department-sections', 'subject-sections', 'subject-groups',
        'subjects', 'roster.people', 'roster.locations',
    ];

    /** These modules remain readable, but all users are blocked from writes. */
    public static function blocks(string $route): bool
    {
        foreach (self::MODULES as $module) {
            foreach (['create', 'store', 'edit', 'update', 'destroy', 'import.create', 'import.store'] as $action) {
                if ($route === $module.'.'.$action) return true;
            }
        }
        return false;
    }

    public static function isIndex(string $route): bool
    {
        foreach (self::MODULES as $module) if ($route === $module.'.index') return true;
        return false;
    }
}
