<?php

namespace App\Support;

use App\Models\EmployeeRequest;

/** English labels (translated with __()) for request types, used by the admin panel, pushes and PDFs. */
class EmployeeRequestLabels
{
    public const TYPES = [
        'leave' => 'Leave',
        'permission' => 'Permission',
        'field_work' => 'Field work',
        'correction' => 'Attendance correction',
    ];

    public const LEAVE_TYPES = [
        'annual' => 'Annual leave',
        'sick' => 'Sick leave',
        'emergency' => 'Emergency leave',
        'unpaid' => 'Unpaid leave',
    ];

    public static function type(EmployeeRequest $request): string
    {
        return $request->type === EmployeeRequest::TYPE_LEAVE && $request->leave_type
            ? self::LEAVE_TYPES[$request->leave_type] ?? 'Leave'
            : self::TYPES[$request->type] ?? $request->type;
    }
}
