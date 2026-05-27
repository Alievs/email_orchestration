<?php

namespace App\Domain\Entity;

use App\Domain\Entity\Entity\DomainEntity;
use App\Domain\ValueObject\CreatedAt;

/**
 * User represents an authenticated user in the system.
 *
 * Tracks:
 * - Authentication credentials (email, password)
 * - User profile information (first_name, last_name)
 * - Lifecycle timestamps (created_at, updated_at)
 *
 * Used in:
 * - R1: Contacts owned by users
 * - R2: Sequences created/owned by users
 * - R3: Sequence emails belonging to users
 */
final class User extends DomainEntity
{
    protected ?CreatedAt $createdAt = null;
    protected ?CreatedAt $updatedAt = null;

    protected ?string $email;
    protected ?string $password;
    protected ?string $firstName;
    protected ?string $lastName;

    public function __construct(
        ?int $id = null,
        ?string $email = null,
        ?string $password = null,
        ?string $firstName = null,
        ?string $lastName = null
    ) {
        $this->email     = $email;
        $this->password  = $password;
        $this->firstName = $firstName;
        $this->lastName  = $lastName;

        parent::__construct($id);
    }

    // ── Factory ────────────────────────────────────────────────────

    public static function create(
        string $email,
        string $password,
        ?string $firstName = null,
        ?string $lastName = null
    ): self {
        return new self(
            null,
            $email,
            $password,
            $firstName,
            $lastName
        );
    }

    // ── Getters ────────────────────────────────────────────────────

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function getCreatedAt(): ?CreatedAt
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?CreatedAt
    {
        return $this->updatedAt;
    }

    // ── Setters ────────────────────────────────────────────────────

    public function setEmail(string $email): void
    {
        $this->email = $email;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    public function setFirstName(?string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function setLastName(?string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function setCreatedAt(CreatedAt $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function setUpdatedAt(CreatedAt $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    // ── Business methods ─────────────────────────────────────────

    /**
     * Get the user's full name.
     */
    public function getFullName(): string
    {
        $parts = array_filter([
            $this->firstName,
            $this->lastName,
        ]);

        return implode(' ', $parts) ?: 'Unknown User';
    }

    /**
     * Check if the user has a complete profile.
     */
    public function hasCompleteProfile(): bool
    {
        return !empty($this->firstName) && !empty($this->lastName);
    }

    /**
     * Update user profile information.
     */
    public function updateProfile(?string $firstName = null, ?string $lastName = null): void
    {
        if ($firstName !== null) {
            $this->firstName = $firstName;
        }

        if ($lastName !== null) {
            $this->lastName = $lastName;
        }
    }
}
