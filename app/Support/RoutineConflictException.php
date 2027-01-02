<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class RoutineConflictException extends ValidationException
{
    public array $conflicts = [];
    public int $totalConflicts = 0;

    public static function make(string $message, array $conflicts, int $total): self
    {
        $exception = self::withMessages(['routine_file' => $message]);
        $exception->conflicts = $conflicts;
        $exception->totalConflicts = $total;
        return $exception;
    }
}
