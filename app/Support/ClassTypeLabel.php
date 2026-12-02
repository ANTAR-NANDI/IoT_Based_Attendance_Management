<?php

namespace App\Support;

class ClassTypeLabel
{
    public static function forAssignment(?string $type): string
    {
        return match ($type) {
            'Class Duty' => 'General Routine',
            'Makeup Class' => 'Makeup Class',
            'Rescheduled Class' => 'Rescheduled Class',
            default => $type ?: '—',
        };
    }
}
