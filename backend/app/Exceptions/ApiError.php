<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class ApiError extends Exception
{
    /**
     * @param  array<string, string>|null  $fields
     * @param  array<string, mixed>|null  $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly ?array $fields = null,
        public readonly ?array $details = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function possibleDuplicate(string $message = 'A similar transaction was created recently.'): self
    {
        return new self('possible_duplicate', $message, 409);
    }

    public static function monthLocked(string $message = 'Adjustments are only allowed for the current month.'): self
    {
        return new self('month_locked', $message, 422);
    }

    public function render(): JsonResponse
    {
        $error = [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ];

        if ($this->fields !== null) {
            $error['fields'] = $this->fields;
        }

        if ($this->details !== null) {
            $error['details'] = $this->details;
        }

        return response()->json(['error' => $error], $this->status);
    }
}
