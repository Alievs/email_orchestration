<?php

namespace App\Domain\Port;

use App\Domain\Entity\SequenceEmail;
use App\Domain\Entity\Contact;

interface DeliveryScheduler
{
    public function schedule(SequenceEmail $email, Contact $contact): void;

    public function reschedule(int $stepId, int $contactId): void;

    public function unsubscribe(int $contactId, int $sequenceId): void;

    public function cancel(int $stepId, int $contactId): void;
}
