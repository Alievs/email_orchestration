<?php

namespace App\Domain\Entity;

use App\Domain\Collection\ContactCollection;
use App\Domain\Collection\SequenceEmailCollection;
use App\Domain\Entity\Entity\DomainEntity;
use App\Domain\Entity\Entity\DomainEntityInterface;
use App\Domain\Entity\EntityTrait\OwnerTrait;
use App\Domain\Entity\EntityTrait\UserTrait;
use App\Domain\Event\SequenceActivated;
use App\Domain\Event\SequenceArchived;
use App\Domain\Event\SequencePaused;
use App\Domain\Event\SequenceSenderUpdated;
use App\Domain\Exception\Sequence\CannotModifyArchivedSequenceException;
use App\Domain\Exception\Sequence\InvalidSenderEmailException;
use App\Domain\Service\CampaignPolicy;
use App\Domain\ValueObject\CreatedAt;
use App\Domain\ValueObject\Sequence\SequenceStatus;

class Sequence extends DomainEntity
{
    use UserTrait;
    use OwnerTrait;

    protected ?CreatedAt $createdAt = null;
    protected ?CreatedAt $updatedAt = null;

    protected ?string $name;
    protected ?string $description;
    protected ?string $senderEmail;
    protected ?string $senderName;
    protected ?int $scoreOpen;
    protected ?int $scoreClick;
    protected ?string $share;
    protected ?string $replyToEmail;

    protected SequenceEmailCollection $sequenceEmails;
    protected ?ContactCollection $contacts = null;

    protected SequenceStatus $status;
    private array $domainEvents = [];

    public function __construct(
        ?int $id = null,
        ?string $name = null,
        ?string $description = null,
        ?string $senderEmail = null,
        ?string $senderName = null,
        ?int $scoreOpen = null,
        ?int $scoreClick = null,
        ?string $replyToEmail = null,
        ?string $share = null
    ) {
        $this->name           = $name;
        $this->description    = $description;
        $this->senderEmail    = $senderEmail;
        $this->senderName     = $senderName;
        $this->scoreOpen      = $scoreOpen;
        $this->scoreClick     = $scoreClick;
        $this->replyToEmail   = $replyToEmail;
        $this->share          = $share;
        $this->sequenceEmails = new SequenceEmailCollection();
        $this->status         = new SequenceStatus(SequenceStatus::DRAFT);
        $this->domainEvents   = [];

        parent::__construct($id);
    }

    // ── Factory ────────────────────────────────────────────────────

    public static function create(
        ?string $name,
        ?string $description,
        ?string $senderEmail,
        ?string $senderName,
        ?int $scoreOpen,
        ?int $scoreClick,
        ?string $replyToEmail,
        ?int $userId
    ): self {
        $sequence = new self(
            null,
            substr($name ?? '', 0, 100),
            $description,
            $senderEmail,
            $senderName,
            $scoreOpen,
            $scoreClick,
            $replyToEmail
        );
        $sequence->addUser(new User($userId));

        return $sequence;
    }

    // ── Business methods ─────────────────────────────────

    /**
     * Updates sender parameters.
     * Cannot be changed for an archived campaign.
     * Validates the email format—the aggregate automatically protects the invariant.
     */
    public function updateSender(
        string $email,
        ?string $name,
        ?string $replyTo
    ): void {
        $this->assertNotArchived();

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidSenderEmailException($email);
        }

        $changed = $this->senderEmail !== $email
            || $this->senderName     !== $name
            || $this->replyToEmail   !== $replyTo;

        if (!$changed) {
            return; // idempotent
        }

        $this->senderEmail  = $email;
        $this->senderName   = $name;
        $this->replyToEmail = $replyTo;

        $this->domainEvents[] = new SequenceSenderUpdated(
            $this->getIdValue(),
            $email
        );
    }

    /**
     * Renaming a campaign.
     * The name is truncated to 100 characters—the business rule lives here,
     * and not in the controller or command.
     */
    public function rename(string $name): void
    {
        $this->assertNotArchived();

        $trimmed = substr(trim($name), 0, 100);

        if (empty($trimmed)) {
            throw new \InvalidArgumentException('Sequence name cannot be empty');
        }

        $this->name = $trimmed;
    }

    /**
     * Updates scoring - points for opening and clicking.
     */
    public function updateScoring(?int $scoreOpen, ?int $scoreClick): void
    {
        $this->assertNotArchived();

        $this->scoreOpen  = $scoreOpen;
        $this->scoreClick = $scoreClick;
    }

    /**
     * Updates campaign description.
     */
    public function updateDescription(?string $description): void
    {
        $this->assertNotArchived();

        $this->description = $description;
    }

    // ── Lifecycle (state transitions) ─────────────────────────────

    public function activate(CampaignPolicy $policy): void
    {
        $policy->assertCanActivate($this);
        $this->status = $this->status->transitionTo(SequenceStatus::ACTIVE);

        $this->domainEvents[] = new SequenceActivated(
            $this->getIdValue(),
            $this->getUserIdValue(),
            $this->senderEmail
        );
    }

    public function pause(string $reason = 'manual'): void
    {
        $this->status = $this->status->transitionTo(SequenceStatus::PAUSED);

        $this->domainEvents[] = new SequencePaused(
            $this->getIdValue(),
            $reason
        );
    }

    public function archive(): void
    {
        $this->status = $this->status->transitionTo(SequenceStatus::ARCHIVED);

        $this->domainEvents[] = new SequenceArchived(
            $this->getIdValue()
        );
    }

    // ── SequenceEmail collection ───────────────────────────────────

    /**
     * Guard: You cannot add a step to an archived campaign.
     */
    public function appendSequenceEmail(SequenceEmail $sequenceEmail): void
    {
        $this->assertNotArchived();

        $this->sequenceEmails->append($sequenceEmail);
    }

    public function getSequenceEmailCollection(): SequenceEmailCollection
    {
        return $this->sequenceEmails;
    }

    // ── Contact collection ─────────────────────────────────────────

    public function appendContact(Contact $contact): void
    {
        $this->contacts->append($contact);
    }

    public function getContactCollection(): ContactCollection
    {
        return $this->contacts;
    }

    // ── Domain events ──────────────────────────────────────────────

    public function popDomainEvents(): array
    {
        $events             = $this->domainEvents;
        $this->domainEvents = [];

        return $events;
    }

    // ── Timestamps ────────────────────────────────────────────────

    public function addCreatedAt(string $value): void
    {
        $this->createdAt = new CreatedAt($value);
    }

    public function getCreatedAt(): ?CreatedAt
    {
        return $this->createdAt;
    }

    public function getCreatedAtFormatted(): ?string
    {
        return $this->createdAt?->getFormatted();
    }

    public function addUpdatedAt(string $value): void
    {
        $this->updatedAt = new CreatedAt($value);
    }

    public function getUpdatedAt(): ?CreatedAt
    {
        return $this->updatedAt;
    }

    public function getUpdatedAtFormatted(): ?string
    {
        return $this->updatedAt?->getFormatted();
    }

    // ── Getters ────────────────────────────────────────────────────

    public function getName(): ?string        { return $this->name; }
    public function getDescription(): ?string { return $this->description; }
    public function getSenderEmail(): ?string { return $this->senderEmail; }
    public function getSenderName(): ?string  { return $this->senderName; }
    public function getScoreOpen(): ?int      { return $this->scoreOpen; }
    public function getScoreClick(): ?int     { return $this->scoreClick; }
    public function getShare(): ?string       { return $this->share; }
    public function getReplyToEmail(): ?string { return $this->replyToEmail; }
    public function getStatus(): SequenceStatus { return $this->status; }

    public function equals(DomainEntityInterface $sequence): bool
    {
        if (null === $sequence->getId()->getValue()
            || null === $this->getId()->getValue()) {
            return $sequence->getName() === $this->getName();
        }

        return parent::equals($sequence);
    }

    // ── Guard helpers ──────────────────────────────────────────────

    private function assertNotArchived(): void
    {
        if ($this->status->isTerminal()) {
            throw new CannotModifyArchivedSequenceException();
        }
    }
}
