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

    /**
     * @param  array<string, mixed>  $details
     */
    public static function monthlyLimitReached(string $message, array $details): self
    {
        return new self('monthly_limit_reached', $message, 409, null, $details);
    }

    public static function deferralNotAllowed(string $message = 'Cannot move overage to next month for this request.'): self
    {
        return new self('deferral_not_allowed', $message, 422);
    }

    public static function quickAddUnavailable(string $message = 'Quick add is not configured.'): self
    {
        return new self('quick_add_unavailable', $message, 503);
    }

    public static function quickAddParseFailed(string $message = 'Could not understand that expense.'): self
    {
        return new self('quick_add_parse_failed', $message, 422);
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
