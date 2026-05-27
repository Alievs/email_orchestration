<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entity\Contact;
use App\Domain\Entity\Sequence;
use App\Domain\Entity\SequenceEmail;
use App\Domain\Entity\SequenceStep;
use App\Domain\Entity\User;
use App\Domain\Port\SchedulingDataQuery;
use App\Domain\ValueObject\Sequence\DelayPolicy;
use Doctrine\DBAL\Connection;

final class DbalSchedulingDataQuery implements SchedulingDataQuery
{
    // Reusable SELECT - all find methods differ only in WHERE
    private const EMAIL_SELECT = '
        SELECT
            e.id            AS email_id,
            e.sequence_id,
            e.user_id,
            e.subject,
            e.content,
            e.status,
            e.order_id,
            e.content_editor,
            s.id            AS step_id,
            s.order_id      AS step_order_id,
            s.delay_value,
            s.delay_type,
            s.sending_hour,
            s.sending_days,
            s.sending_window
        FROM sequence_emails e
        JOIN sequence_steps  s ON s.id = e.step_id
    ';

    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function findFirstEmailBySequence(int $sequenceId): ?SequenceEmail
    {
        $row = $this->connection->fetchAssociative(
            self::EMAIL_SELECT .
            "WHERE e.sequence_id = :seq
               AND e.status      = 'published'
             ORDER BY s.order_id ASC
             LIMIT 1",
            ['seq' => $sequenceId],
        );

        return $row ? $this->hydrateEmail($row) : null;
    }

    public function findEmailByStep(int $stepId): ?SequenceEmail
    {
        $row = $this->connection->fetchAssociative(
            self::EMAIL_SELECT .
            "WHERE e.step_id = :step
               AND e.status  = 'published'
             LIMIT 1",
            ['step' => $stepId],
        );

        return $row ? $this->hydrateEmail($row) : null;
    }

    public function findEmailById(int $sequenceEmailId): ?SequenceEmail
    {
        $row = $this->connection->fetchAssociative(
            self::EMAIL_SELECT .
            'WHERE e.id = :id LIMIT 1',
            ['id' => $sequenceEmailId],
        );

        return $row ? $this->hydrateEmail($row) : null;
    }

    public function findContact(int $contactId): ?Contact
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, email, first_name, last_name,
                    is_unsubscribed, last_bounce_type, score
             FROM contacts
             WHERE id = :id',
            ['id' => $contactId],
        );

        if ($row === false) {
            return null;
        }

        return new Contact(
            (int)  $row['id'],
            $row['email'],
            $row['first_name'],
            $row['last_name'],
            (bool) $row['is_unsubscribed'],
            $row['last_bounce_type'],
            (int)  $row['score'],
        );
    }

    public function findNextEmailInSequence(int $sequenceId, int $afterOrderId): ?SequenceEmail
    {
        $row = $this->connection->fetchAssociative(
            self::EMAIL_SELECT .
            "WHERE e.sequence_id = :seq
           AND e.status      = 'published'
           AND s.order_id    > :after
         ORDER BY s.order_id ASC
         LIMIT 1",
            ['seq' => $sequenceId, 'after' => $afterOrderId],
        );

        return $row ? $this->hydrateEmail($row) : null;
    }

    // ── Hydration ─────────────────────────────────────────────────────────────

    private function hydrateEmail(array $row): SequenceEmail
    {
        $sendingDays = $row['sending_days'] !== null
            ? json_decode($row['sending_days'], true, 512, JSON_THROW_ON_ERROR)
            : null;

        $delayPolicy = new DelayPolicy(
            (int) $row['delay_value'],
            $row['delay_type'],
            $row['sending_hour'],
            $sendingDays,
        );

        $step = new SequenceStep(
            (int) $row['step_id'],
            (int) $row['step_order_id'],
            $delayPolicy,
            $row['sending_window'],
        );

        $email = new SequenceEmail(
            (int) $row['email_id'],
            $row['subject'],
            $row['content'],
            $row['status'],
            $row['order_id'] !== null ? (int) $row['order_id'] : null,
            $row['content_editor'],
        );

        $email->attachStep($step);
        $email->addSequence(new Sequence((int) $row['sequence_id']));
        $email->addUser(new User((int) $row['user_id']));

        return $email;
    }
}
