<?php

namespace App\Services;

use Exception;
use Illuminate\Http\JsonResponse;

/** A business-rule failure that is shown to the employee as-is. */
class AttendanceException extends Exception
{
    public function __construct(string $message, public string $errorCode = 'attendance_error', public int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode], $this->status);
    }
}
