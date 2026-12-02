<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class ApiError extends Exception
{
    /**
     * @param  array<string, string>|null  $fields
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly ?array $fields = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function possibleDuplicate(string $message = 'A similar transaction was created recently.'): self
    {
        return new self('possible_duplicate', $message, 409);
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

        return response()->json(['error' => $error], $this->status);
    }
}
