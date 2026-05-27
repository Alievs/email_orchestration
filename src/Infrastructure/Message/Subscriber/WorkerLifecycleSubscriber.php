<?php

namespace App\Infrastructure\Message\Subscriber;

use App\Infrastructure\Logging\CorrelationContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

final class WorkerLifecycleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            WorkerMessageReceivedEvent::class => 'onReceived',
            WorkerMessageHandledEvent::class  => 'onHandled',
            WorkerMessageFailedEvent::class   => 'onFailed',
            WorkerRunningEvent::class         => 'onHeartbeat',
        ];
    }

    /**
     * Called BEFORE handler executes.
     *
     * reset() here — not after handling — ensures that if the handler
     * throws, context from the failed message does not leak into
     * the next message. CorrelationDispatchMiddleware will restore
     * the correct context from the stamp immediately after.
     */
    public function onReceived(WorkerMessageReceivedEvent $event): void
    {
        CorrelationContext::reset();
        CorrelationContext::enrich(['workerName' => $event->getReceiverName()]);

        $this->logger->info('worker.message.received', [
            'message_class' => $event->getEnvelope()->getMessage()::class,
            'receiver'      => $event->getReceiverName(),
        ]);
    }

    public function onHandled(WorkerMessageHandledEvent $event): void
    {
        $this->logger->info('worker.message.handled', [
            'message_class' => $event->getEnvelope()->getMessage()::class,
        ]);
    }

    /**
     * willRetry() === true  → RetryMiddleware scheduled a retry
     * willRetry() === false → message went to dead-letter
     */
    public function onFailed(WorkerMessageFailedEvent $event): void
    {
        $throwable = $event->getThrowable();

        $this->logger->error('worker.message.failed', [
            'message_class'     => $event->getEnvelope()->getMessage()::class,
            'will_retry'        => $event->willRetry(),
            'exception.class'   => $throwable::class,
            'exception.message' => $throwable->getMessage(),
            'exception.code'    => $throwable->getCode(),
        ]);
    }

    /**
     * Emitted periodically while the worker is running.
     * Proves the worker is alive even when queue is empty.
     * Absence of heartbeat logs = worker is stuck or dead.
     */
    public function onHeartbeat(WorkerRunningEvent $event): void
    {
        $this->logger->info('worker.heartbeat', [
            'is_idle' => $event->isWorkerIdle(),
        ]);
    }
}
