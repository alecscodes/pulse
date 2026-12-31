<?php

namespace App\Services;

use App\Enums\SslStatus;
use Illuminate\Support\Carbon;

final readonly class SslCheckResult
{
    public function __construct(
        public SslStatus $status,
        public ?string $issuer = null,
        public ?Carbon $validFrom = null,
        public ?Carbon $expiresAt = null,
        public ?string $error = null,
    ) {}
}
