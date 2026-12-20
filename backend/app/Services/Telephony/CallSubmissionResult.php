<?php

namespace App\Services\Telephony;

use App\Enums\CallOutcome;

class CallSubmissionResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly ?string $providerCallId = null,
        public readonly ?int $httpStatus = null,
        public readonly bool $ambiguousTimeout = false,
        public readonly bool $rateLimited = false,
        public readonly bool $authFailed = false,
        public readonly ?string $errorMessage = null,
        public readonly array $responseRedacted = [],
        public readonly ?CallOutcome $immediateMockOutcome = null,
    ) {}
}
