<?php

namespace ActiveLayer\Laravel;

use Illuminate\Contracts\Support\Arrayable;

/**
 * The result of a spam check.
 *
 * @implements Arrayable<string, mixed>
 */
final class Verdict implements Arrayable
{
    public const STATUS_CHECKED = 'checked';

    public const STATUS_FAILED_OPEN = 'failed_open';

    public const STATUS_SKIPPED = 'skipped';

    private function __construct(
        private readonly bool $spam,
        private readonly ?string $detectionId,
        private readonly ?float $executionTime,
        private readonly string $status,
        private readonly ?string $reason = null,
    ) {}

    public static function spam(?string $detectionId = null, ?float $executionTime = null): self
    {
        return new self(true, $detectionId, $executionTime, self::STATUS_CHECKED);
    }

    public static function clean(?string $detectionId = null, ?float $executionTime = null): self
    {
        return new self(false, $detectionId, $executionTime, self::STATUS_CHECKED);
    }

    /**
     * The API could not be reached or returned an error, and the submission
     * was let through.
     */
    public static function failOpen(string $reason): self
    {
        return new self(false, null, null, self::STATUS_FAILED_OPEN, $reason);
    }

    /**
     * No API call was made: checks are disabled or no key is configured.
     */
    public static function skipped(string $reason): self
    {
        return new self(false, null, null, self::STATUS_SKIPPED, $reason);
    }

    /**
     * Build a verdict from an API response body. Only a JSON true counts as
     * spam; the client rejects bodies without a boolean is_spam beforehand.
     *
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(array $response): self
    {
        $detectionId = $response['detection_id'] ?? null;
        $executionTime = $response['execution_time'] ?? null;

        return new self(
            ($response['is_spam'] ?? null) === true,
            is_scalar($detectionId) && (string) $detectionId !== '' ? (string) $detectionId : null,
            is_numeric($executionTime) ? (float) $executionTime : null,
            self::STATUS_CHECKED,
        );
    }

    public function isSpam(): bool
    {
        return $this->spam;
    }

    public function isClean(): bool
    {
        return ! $this->spam;
    }

    public function detectionId(): ?string
    {
        return $this->detectionId;
    }

    public function executionTime(): ?float
    {
        return $this->executionTime;
    }

    /**
     * Whether the API actually returned this verdict.
     */
    public function wasChecked(): bool
    {
        return $this->status === self::STATUS_CHECKED;
    }

    public function failedOpen(): bool
    {
        return $this->status === self::STATUS_FAILED_OPEN;
    }

    public function wasSkipped(): bool
    {
        return $this->status === self::STATUS_SKIPPED;
    }

    public function status(): string
    {
        return $this->status;
    }

    /**
     * Why the check failed open or was skipped.
     */
    public function reason(): ?string
    {
        return $this->reason;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'is_spam' => $this->spam,
            'detection_id' => $this->detectionId,
            'execution_time' => $this->executionTime,
            'status' => $this->status,
            'reason' => $this->reason,
        ];
    }
}
