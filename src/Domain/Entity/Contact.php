<?php

namespace App\Domain\Entity;

use App\Domain\Entity\Entity\DomainEntity;
use App\Domain\Entity\EntityTrait\OwnerTrait;
use App\Domain\Entity\EntityTrait\UserTrait;
use App\Domain\ValueObject\CreatedAt;

/**
 * Contact represents an email recipient in a sequence.
 *
 * Tracks:
 * - Basic contact info (email, name)
 * - Subscription status (active, unsubscribed)
 * - Bounce tracking (for R3 fallback chain)
 * - Scoring (from sequence activities: opens, clicks)
 *
 * Used in:
 * - R1: Adding contacts to sequences
 * - R3: Permanent failure → unsubscribe update
 * - R5: Contact history in correlation logs
 */
final class Contact extends DomainEntity
{
    use UserTrait;
    use OwnerTrait;

    protected ?CreatedAt $createdAt = null;
    protected ?CreatedAt $updatedAt = null;

    protected ?string $email;
    protected ?string $firstName;
    protected ?string $lastName;
    protected ?bool $isUnsubscribed = false;
    protected ?string $lastBounceType = null;  // hard|soft|complaint
    protected ?int $score = 0;

    public function __construct(
        ?int $id = null,
        ?string $email = null,
        ?string $firstName = null,
        ?string $lastName = null,
        ?bool $isUnsubscribed = false,
        ?string $lastBounceType = null,
        ?int $score = 0
    ) {
        $this->email            = $email;
        $this->firstName        = $firstName;
        $this->lastName         = $lastName;
        $this->isUnsubscribed   = $isUnsubscribed;
        $this->lastBounceType   = $lastBounceType;
        $this->score            = $score;

        parent::__construct($id);
    }

    // ── Factory ────────────────────────────────────────────────────

    public static function create(
        string $email,
        ?string $firstName = null,
        ?string $lastName = null,
        ?int $userId = null
    ): self {
        $contact = new self(
            null,
            $email,
            $firstName,
            $lastName,
            false,
            null,
            0
        );

        if ($userId !== null) {
            $contact->addUser(new User($userId));
        }

        return $contact;
    }

    // ── Business methods ─────────────────────────────────

    /**
     * Permanently unsubscribe after hard bounce or complaint.
     * Used by FallbackChain when ErrorClass::TERMINAL is encountered.
     */
    public function unsubscribe(string $reason = 'hard_bounce'): void
    {
        $this->isUnsubscribed = true;
        $this->lastBounceType = $reason;
    }

    /**
     * Record that contact hard-bounced.
     * May trigger unsubscribe depending on policy.
     */
    public function recordHardBounce(): void
    {
        $this->lastBounceType = 'hard';
    }

    /**
     * Record that contact soft-bounced.
     * Does not auto-unsubscribe; retry policy decides next step.
     */
    public function recordSoftBounce(): void
    {
        $this->lastBounceType = 'soft';
    }

    /**
     * Add score from contact activity (open, click).
     * Used for R1 test verification.
     */
    public function addScore(int $points): void
    {
        $this->score = ($this->score ?? 0) + $points;
    }

    // ── Getters ────────────────────────────────────────────────────

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function isUnsubscribed(): bool
    {
        return $this->isUnsubscribed ?? false;
    }

    public function getLastBounceType(): ?string
    {
        return $this->lastBounceType;
    }

    public function getScore(): int
    {
        return $this->score ?? 0;
    }

    public function addCreatedAt(string $value): void
    {
        $this->createdAt = new CreatedAt($value);
    }

    public function getCreatedAt(): ?CreatedAt
    {
        return $this->createdAt;
    }

    public function addUpdatedAt(string $value): void
    {
        $this->updatedAt = new CreatedAt($value);
    }

    public function getUpdatedAt(): ?CreatedAt
    {
        return $this->updatedAt;
    }
}
