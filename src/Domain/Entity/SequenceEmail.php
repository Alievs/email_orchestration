<?php

namespace App\Domain\Entity;

use App\Domain\Entity\Entity\DomainEntity;
use App\Domain\Entity\EntityTrait\UserTrait;
use App\Domain\Event\SequenceEmailPublished;
use App\Domain\Event\SequenceEmailRescheduled;
use App\Domain\Exception\Sequence\CannotPublishWithoutContentException;
use App\Domain\Exception\Sequence\CannotPublishWithoutSubjectException;
use App\Domain\ValueObject\CreatedAt;
use App\Domain\ValueObject\Sequence\DelayPolicy;
use App\Domain\ValueObject\Sequence\Status;

class SequenceEmail extends DomainEntity
{
    use UserTrait;

    protected ?CreatedAt $createdAt = null;
    protected ?CreatedAt $updatedAt = null;

    protected ?Sequence $sequence = null;
    protected SequenceStep $step;

    protected ?string $subject;
    protected ?string $content;
    protected ?Status $status;
    protected ?string $contentEditor;
    protected ?int $orderId;
    private array $domainEvents = [];

    public function __construct(
        ?int $id = null,
        ?string $subject = null,
        ?string $content = null,
        ?string $status = null,
        ?int $orderId = null,
        ?string $contentEditor = null
    ) {
        $this->subject       = $subject;
        $this->content       = $content;
        $this->status    = $status !== null ? Status::fromString($status) : null;
        $this->orderId       = $orderId;
        $this->contentEditor = $contentEditor;

        parent::__construct($id);
    }

    // ── Factory ────────────────────────────────────────────────────

    public static function create(
        string $subject,
        ?string $content,
        string $status,
        int $orderId,
        ?string $contentEditor,
        int $sequenceId,
        int $userId,
        SequenceStep $step
    ): self {
        $self = new self(
            null,
            $subject,
            $content,
            $status,
            $orderId,
            $contentEditor
        );

        $self->addSequence(new Sequence($sequenceId));
        $self->addUser(new User($userId));
        $self->attachStep($step);

        return $self;
    }

    // ── Business methods ─────────────────────────────────

    /**
     * Publishing a letter.
     * The aggregate itself checks invariants—it's not possible from outside.
     * Setting status='published' bypasses this method.
     */
    public function publish(): void
    {
        if ($this->status === Status::PUBLISHED) {
            return; // idempotent
        }

        if (empty($this->subject)) {
            throw new CannotPublishWithoutSubjectException();
        }

        if (empty($this->content)) {
            throw new CannotPublishWithoutContentException();
        }

        $this->status = Status::PUBLISHED;

        $this->domainEvents[] = new SequenceEmailPublished(
            $this->getIdValue(),
            $this->sequence?->getIdValue()
        );
    }

    /**
     * Return to draft - for example, when editing
     * an already published email.
     */
    public function revertToDraft(): void
    {
        $this->status = Status::DRAFT;
    }

    /**
     * Delay update.
     * Rich: The email itself knows how to update the DelayPolicy
     * and raise an event to recalculate the schedule.
     */
    public function reschedule(DelayPolicy $newPolicy): void
    {
        $this->step->updateDelayPolicy($newPolicy);

        $this->domainEvents[] = new SequenceEmailRescheduled(
            $this->getIdValue(),
            $newPolicy
        );
    }

    /**
     * Update email content.
     * If the email has been published, it will automatically be returned to draft.
     */
    public function updateContent(
        string $subject,
        ?string $content,
        ?string $contentEditor
    ): void {
        $wasPublished = $this->status === Status::PUBLISHED;

        $this->subject       = $subject;
        $this->content       = $content;
        $this->contentEditor = $contentEditor;

        if ($wasPublished) {
            $this->revertToDraft();
        }
    }

    /**
     * Linked to campaign step.
     */
    public function attachStep(SequenceStep $step): void
    {
        $this->step = $step;
    }

    // ── Domain events ──────────────────────────────────────────────

    public function popDomainEvents(): array
    {
        $events             = $this->domainEvents;
        $this->domainEvents = [];

        return $events;
    }

    // ── Relations ─────────────────────────────────────────────────

    public function addSequence(Sequence $sequence): void
    {
        $this->sequence = $sequence;
    }

    public function getSequence(): Sequence
    {
        return $this->sequence;
    }

    public function getStep(): SequenceStep
    {
        return $this->step;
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

    public function getSubject(): ?string        { return $this->subject; }
    public function getContent(): ?string        { return $this->content; }
    public function getContentEditor(): ?string  { return $this->contentEditor; }
    public function getOrderId(): ?int           { return $this->orderId; }

    public function getStatus(): ?string
    {
        return $this->status?->getValue();
    }
}
