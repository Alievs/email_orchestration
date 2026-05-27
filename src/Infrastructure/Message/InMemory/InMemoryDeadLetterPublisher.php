<?php

namespace App\Infrastructure\Message\InMemory;

use App\Infrastructure\Message\Dlq\DeadLetterPublisher;
use Symfony\Component\Messenger\Envelope;

/**
 * In-memory dead-letter sink for stress tests and unit tests.
 *
 * Usage in a stress run:
 *
 *   $dlq = new InMemoryDeadLetterPublisher();
 *   // ... run scenario ...
 *   $this->assertLessThan(5, $dlq->count(), 'Too many dead-lettered messages');
 *   $this->assertEmpty($dlq->getByCause(ProviderUnavailableException::class));
 */
final class InMemoryDeadLetterPublisher implements DeadLetterPublisher
{
    /** @var list<array{message: object, primary: string, secondary: string|null, class: string, at: \DateTimeImmutable}> */
    private array $letters = [];
    private int   $count   = 0;

    public function publish(
        Envelope $envelope,
        \Throwable $primaryError,
        ?\Throwable $secondaryError = null,
    ): void {
        $this->count++;
        $this->letters[] = [
            'message'         => $envelope->getMessage(), //comment out for stress test
            'message_class'   => $envelope->getMessage()::class,
            'primary_error'   => $primaryError->getMessage(),
            'primary_class'   => $primaryError::class,
            'secondary_error' => $secondaryError?->getMessage(),
            'secondary_class' => $secondaryError ? $secondaryError::class : null,
            'at'              => new \DateTimeImmutable(),
        ];
    }

    /** All dead-lettered entries in insertion order. */
    public function getAll(): array
    {
        return $this->letters;
    }

    public function count(): int
    {
        return  $this->count;
    }

    /**
     * Filter by the FQCN of the primary exception that caused the dead-letter.
     * Useful for assertions: "no BAD_DATA should have been dead-lettered".
     */
    public function getByCause(string $exceptionClass): array
    {
        return array_values(
            array_filter(
                $this->letters,
                fn(array $entry) => $entry['primary_class'] === $exceptionClass,
            )
        );
    }

    /** Clear all collected entries between test cases. */
    public function reset(): void
    {
        $this->letters = [];
    }
}
