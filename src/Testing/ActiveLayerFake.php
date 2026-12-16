<?php

namespace ActiveLayer\Laravel\Testing;

use ActiveLayer\Laravel\ActiveLayer;
use ActiveLayer\Laravel\Verdict;
use Closure;
use PHPUnit\Framework\Assert;

/**
 * A client that never calls the API and returns the verdicts you set.
 *
 * The SubmissionChecked and SpamDetected events are still dispatched.
 */
class ActiveLayerFake extends ActiveLayer
{
    /** @var bool|Verdict|Closure(array<string, mixed>): (bool|Verdict) */
    private bool|Verdict|Closure $default = false;

    /** @var list<bool|Verdict> */
    private array $sequence = [];

    /** @var list<array{submission: array<string, mixed>, verdict: Verdict}> */
    private array $checks = [];

    /** @var list<array{detection_id: string, is_spam: bool}> */
    private array $feedback = [];

    /**
     * Set the verdict for every following check.
     *
     * @param  bool|Verdict|Closure(array<string, mixed>): (bool|Verdict)  $verdict
     */
    public function respondWith(bool|Verdict|Closure $verdict): static
    {
        $this->default = $verdict;

        return $this;
    }

    public function spam(): static
    {
        return $this->respondWith(true);
    }

    public function clean(): static
    {
        return $this->respondWith(false);
    }

    /**
     * Behave as if the API was unreachable and the check failed open.
     */
    public function failOpen(string $reason = 'fake'): static
    {
        return $this->respondWith(Verdict::failOpen($reason));
    }

    /**
     * Queue verdicts for the next checks, in order. Later checks fall back to
     * the default verdict.
     */
    public function sequence(bool|Verdict ...$verdicts): static
    {
        $this->sequence = array_values($verdicts);

        return $this;
    }

    public function feedback(string $detectionId, bool $isSpam): bool
    {
        $this->feedback[] = ['detection_id' => $detectionId, 'is_spam' => $isSpam];

        return true;
    }

    public function verify(): bool
    {
        return true;
    }

    /**
     * @return list<array{submission: array<string, mixed>, verdict: Verdict}>
     */
    public function checks(): array
    {
        return $this->checks;
    }

    /**
     * Assert that a check was made, optionally one whose submission (and
     * verdict) passes the given callback.
     *
     * @param  (Closure(array<string, mixed>, Verdict): bool)|null  $callback
     */
    public function assertChecked(?Closure $callback = null): static
    {
        $matches = array_filter(
            $this->checks,
            static fn (array $check): bool => $callback === null || $callback($check['submission'], $check['verdict']),
        );

        Assert::assertNotEmpty($matches, 'No matching submission was checked by ActiveLayer.');

        return $this;
    }

    public function assertCheckedTimes(int $times): static
    {
        Assert::assertCount($times, $this->checks, sprintf(
            'Expected %d ActiveLayer checks, but %d were made.',
            $times,
            count($this->checks),
        ));

        return $this;
    }

    public function assertNothingChecked(): static
    {
        return $this->assertCheckedTimes(0);
    }

    public function assertFeedbackSent(string $detectionId, ?bool $isSpam = null): static
    {
        $matches = array_filter(
            $this->feedback,
            static fn (array $feedback): bool => $feedback['detection_id'] === $detectionId
                && ($isSpam === null || $feedback['is_spam'] === $isSpam),
        );

        Assert::assertNotEmpty($matches, sprintf('No matching feedback was sent for detection [%s].', $detectionId));

        return $this;
    }

    public function assertNoFeedbackSent(): static
    {
        Assert::assertSame([], $this->feedback, 'Feedback was sent to ActiveLayer unexpectedly.');

        return $this;
    }

    protected function resolveVerdict(array $payload): Verdict
    {
        $verdict = $this->sequence !== [] ? array_shift($this->sequence) : $this->default;

        if ($verdict instanceof Closure) {
            $verdict = $verdict($payload);
        }

        if (is_bool($verdict)) {
            $detectionId = 'fake-'.(count($this->checks) + 1);

            $verdict = $verdict ? Verdict::spam($detectionId) : Verdict::clean($detectionId);
        }

        $this->checks[] = ['submission' => $payload, 'verdict' => $verdict];

        return $verdict;
    }
}
