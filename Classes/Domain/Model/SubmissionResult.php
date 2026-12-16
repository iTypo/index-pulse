<?php
declare(strict_types=1);

namespace RS\IndexPulse\Domain\Model;

final readonly class SubmissionResult
{
    public function __construct(
        public array $urls,
        public ?int $status,
    ) {}

    public function successful(): bool
    {
        return in_array($this->status, [null, 200, 202], true);
    }

    public function message(): string
    {
        return match ($this->status) {
            null => 'DRY RUN - no HTTP request sent',
            200 => 'URLs received by IndexNow',
            202 => 'Accepted, key verification pending',
            400 => 'Invalid request',
            403 => 'Key verification failed',
            422 => 'Check URL ownership and key scope',
            429 => 'Rate limit reached, retry later',
            default => 'Unexpected IndexNow response',
        };
    }
}
