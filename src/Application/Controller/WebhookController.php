<?php

namespace App\Application\Controller;

use App\Infrastructure\Command\CommandBus;
use App\Infrastructure\Command\ProcessCallbackCommand;
use App\Infrastructure\Logging\CorrelationContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entry point for provider webhook callbacks.
 *
 * Correlation strategy for callbacks:
 *   correlationId → fresh UUID (provider doesn't know our IDs)
 *   causationId   → providerMessageId from payload
 *
 * This links the callback correlation chain to the original
 * send correlation chain via providerMessageId:
 *
 *   Send chain:     correlation_id=AAA, provider_msg_id=mg-123
 *   Callback chain: correlation_id=BBB, causation_id=mg-123
 *
 * Kibana query to find both ends:
 *   provider_msg_id:"mg-123" OR causation_id:"mg-123"
 */
final class WebhookController
{
    public function __construct(
        private readonly CommandBus      $commandBus,
        private readonly LoggerInterface $logger,
    ) {}

    public function handleMailgunWebhook(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (!$this->isValidMailgunPayload($payload)) {
            return new JsonResponse(
                ['error' => 'invalid_payload'],
                Response::HTTP_BAD_REQUEST
            );
        }

        $eventData         = $payload['event-data'];
        $eventType         = $eventData['event'];
        $providerMessageId = $eventData['message']['headers']['message-id'] ?? null;

        /**
         * Initialize correlation context for this callback chain.
         * causationId = providerMessageId creates the link between
         * this callback and the original send event.
         */
        CorrelationContext::initialize(
            causationId: $providerMessageId,
        );
        CorrelationContext::enrich(['provider' => 'mailgun']);

        $this->logger->info('webhook.received', [
            'event_type'          => $eventType,
            'provider_message_id' => $providerMessageId,
        ]);

        try {
            $this->commandBus->dispatch(new ProcessCallbackCommand(
                providerMessageId: $providerMessageId,
                callbackType:      $this->normalizeEventType($eventType),
                provider:          'mailgun',
                payload:           $payload,
            ));

            $this->logger->info('webhook.processed', [
                'event_type'          => $eventType,
                'provider_message_id' => $providerMessageId,
            ]);

            return new JsonResponse(['status' => 'ok']);

        } catch (\Throwable $e) {
            $this->logger->error('webhook.failed', [
                'event_type'        => $eventType,
                'exception.class'   => $e::class,
                'exception.message' => $e->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'processing_failed'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Normalizes Mailgun event names to our internal callback types.
     * open         → open
     * click        → click
     * permanent_fail → bounce_hard
     * temporary_fail → bounce_soft
     * unsubscribed → unsubscribe
     */
    private function normalizeEventType(string $mailgunEvent): string
    {
        return match ($mailgunEvent) {
            'opened'           => 'open',
            'clicked'          => 'click',
            'permanent_fail'   => 'bounce_hard',
            'temporary_fail'   => 'bounce_soft',
            'unsubscribed'     => 'unsubscribe',
            default            => $mailgunEvent,
        };
    }

    private function isValidMailgunPayload(?array $payload): bool
    {
        return isset(
            $payload['event-data']['event'],
            $payload['event-data']['message']['headers']['message-id']
        );
    }
}
