<?php

namespace App\Support;

class RoutineConflictCollector
{
    private const LIMIT = 10000;
    public array $items = [];
    public int $total = 0;
    public ?string $firstMessage = null;

    public function add(array $candidate, array $other, array $reasons, string $message): void
    {
        $this->total++;
        $this->firstMessage ??= $message;
        if (count($this->items) < self::LIMIT) $this->items[] = ['candidate' => $candidate, 'other' => $other, 'reasons' => $reasons];
    }

    public function throwIfAny(): void
    {
        if ($this->total) throw RoutineConflictException::make($this->firstMessage, $this->items, $this->total);
    }
}
