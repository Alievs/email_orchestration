<?php

namespace App\Application\EventHandler;

use App\Domain\Event\SequenceActivated;
use App\Domain\Port\DeliveryScheduler;
use App\Domain\Port\SchedulingDataQuery;
use App\Domain\Port\SequenceEnrollmentRepository;
use App\Domain\Port\TransactionManager;
use App\Domain\Repository\SequenceActivationLogRepository;
use Psr\Log\LoggerInterface;

/**
 * Triggered when a Sequence transitions to 'active'.
 *
 * Two cases handled:
 *
 * Case 1 — First activation (draft → active):
 *   Contacts with current_step_id = NULL get step-1 scheduled.
 *
 * Case 2 — Reactivation (paused → active):
 *   Contacts resume from current_step_id using updated DelayPolicy (nextSendAt from now).
 *
 * Why isn't there a single key for the entire eventId:
 * If the handler crashes after tryMarkDone but before scheduler->schedule(),
 * event redelivery is ignored—contacts are permanently lost.
 *
 * Why is there a per-contact transaction:
 * A single contact crashes (findContact timeout, scheduler unavailable)
 * Doesn't roll back already scheduled contacts. Each contact is independent.
 *
 * The key of the (eventId, contactId) pair is unique:
 * One eventId = one activation. Redelivery of the same event →
 * tryRecord will return false for already processed contacts → skip.
 * Next activation → new eventId → new cycle with clear keys.
 */
final class SequenceActivatedHandler
{
    public function __construct(
        private readonly SequenceActivationLogRepository $activationLog,
        private readonly TransactionManager              $transaction,
        private readonly SequenceEnrollmentRepository    $contacts,
        private readonly SchedulingDataQuery             $data,
        private readonly DeliveryScheduler               $scheduler,
        private readonly LoggerInterface                 $logger,
    ) {}

    public function __invoke(SequenceActivated $event): void
    {
        $scheduled = 0;
        $skipped   = 0;

        // ── Case 1: first activation ──────────────────────────────────────────
        $unstarted  = $this->contacts->findUnstartedBySequence($event->sequenceId);
        $firstEmail = $this->data->findFirstEmailBySequence($event->sequenceId);

        if ($firstEmail !== null) {
            foreach ($unstarted as ['contactId' => $contactId]) {
                $result = $this->transaction->run(
                    function () use ($event, $contactId, $firstEmail): string {
                        // INSERT IGNORE на (eventId, contactId) — атомарная idempotency
                        if (!$this->activationLog->tryRecord($event->eventId, $contactId)) {
                            return 'duplicate';
                        }

                        $contact = $this->data->findContact($contactId);

                        if ($contact === null || $contact->isUnsubscribed()) {
                            return $contact === null ? 'not_found' : 'unsubscribed';
                        }

                        $this->scheduler->schedule($firstEmail, $contact);

                        return 'scheduled';
                    }
                );

                match ($result) {
                    'scheduled'   => $scheduled++,
                    'duplicate'   => null, // redeliver event - already processed
                    default       => $this->logger->warning('sequence.activated.contact_skipped', [
                            'sequence_id' => $event->sequenceId,
                            'contact_id'  => $contactId,
                            'reason'      => $result,
                        ]) && $skipped++,
                };
            }
        }

        // ── Case 2: reactivation — resume paused contacts ─────────────────────
        $paused = $this->contacts->findPausedBySequence($event->sequenceId);

        foreach ($paused as ['contactId' => $contactId, 'stepId' => $stepId]) {
            $result = $this->transaction->run(
                function () use ($event, $contactId, $stepId): string {
                    // The 'resume' suffix isolates keys of the same eventId from case-1.
                    // Without the suffix, a contact from paused could match the key
                    // of the same contactId from unstarted upon reactivation.
                    if (!$this->activationLog->tryRecord($event->eventId . '.resume', $contactId)) {
                        return 'duplicate';
                    }

                    $email   = $this->data->findEmailByStep($stepId);
                    $contact = $this->data->findContact($contactId);

                    if ($email === null) {
                        return 'email_not_found';
                    }

                    if ($contact === null || $contact->isUnsubscribed()) {
                        return $contact === null ? 'not_found' : 'unsubscribed';
                    }

                    $this->scheduler->schedule($email, $contact);

                    return 'scheduled';
                }
            );

            match ($result) {
                'scheduled' => $scheduled++,
                'duplicate' => null,
                default     => $this->logger->warning('sequence.activated.resume_skipped', [
                        'sequence_id' => $event->sequenceId,
                        'contact_id'  => $contactId,
                        'step_id'     => $stepId,
                        'reason'      => $result,
                    ]) && $skipped++,
            };
        }

        // resumePausedEnrollments — idempotent UPDATE statuses,
        // safe to call outside per-contact transaction
        if (count($paused) > 0) {
            $this->contacts->resumePausedEnrollments($event->sequenceId);
        }

        $this->logger->info('sequence.activated.done', [
            'event_id'    => $event->eventId,
            'sequence_id' => $event->sequenceId,
            'scheduled'   => $scheduled,
            'skipped'     => $skipped,
        ]);
    }
}
