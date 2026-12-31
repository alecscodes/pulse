<?php

namespace App\Services\Domain;

use App\Enums\DomainStatus;
use Illuminate\Support\Carbon;

final readonly class DomainLookupResult
{
    public function __construct(
        public DomainStatus $status,
        public ?Carbon $expiresAt = null,
        public ?string $source = null,
        public ?string $server = null,
        public ?string $error = null,
    ) {}

    public static function failed(string $error, ?string $source = null, ?string $server = null): self
    {
        return new self(DomainStatus::Failed, source: $source, server: $server, error: $error);
    }

    /**
     * Whether the registry gave a final answer, so asking another source is pointless.
     */
    public function isConclusive(): bool
    {
        return $this->status !== DomainStatus::Failed;
    }
}
