<?php

namespace App\Infrastructure\Message\Middleware;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

abstract class ConsumerOnlyMiddleware implements MiddlewareInterface
{
    final public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        // Only on the worker side (consume), not on the producer side (dispatch)
        if ($envelope->last(ReceivedStamp::class) === null) {
            return $stack->next()->handle($envelope, $stack);
        }

        return $this->handleConsumed($envelope, $stack);
    }

    abstract protected function handleConsumed(
        Envelope $envelope,
        StackInterface $stack,
    ): Envelope;
}
