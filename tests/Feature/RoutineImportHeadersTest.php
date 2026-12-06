<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineImportController;
use ReflectionMethod;
use Tests\TestCase;

class RoutineImportHeadersTest extends TestCase
{
    public function test_required_marker_is_accepted_in_template_and_legacy_headers(): void
    {
        $method = new ReflectionMethod(RoutineImportController::class, 'resolveRows');
        $controller = app(RoutineImportController::class);
        foreach ([
            ['Day *', 'In Time *', 'Out Time *', 'Subject Code *', 'Subject Section', 'Teacher Name *', 'Teacher Code *', 'Room Number *'],
            ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Teacher Name', 'Teacher Code', 'Room Number'],
        ] as $headers) {
            try {
                $method->invoke($controller, [$headers, ['invalid-day', '09:00', '10:00', 'CSE101', '', 'Teacher', '123', '101']], 1, 1, '2026-01-01', '2026-01-31');
                $this->fail('The invalid day should be rejected after recognizing the headers.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Row 2: provide a valid day', $exception->getMessage());
            }
        }
    }
}
