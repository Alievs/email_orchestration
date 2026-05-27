<?php

namespace App\Infrastructure\Logging;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
/**
 * Symfony HTTP middleware — initializes correlation context
 * at the start of every HTTP request.
 *
 * Priority: must run before any controller or event listener
 * that might log something. Register with high priority in services.yaml:
 *
 *
 * Header contract:
 *   X-Correlation-ID  → re-use existing ID (request came from another service)
 *   X-Causation-ID    → ID of the event/request that triggered this one
 *   (neither present) → generate fresh UUID
 */
final class CorrelationMiddleware
{
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        CorrelationContext::initialize(
            correlationId: $request->headers->get('X-Correlation-ID') ?: null,
            causationId:   $request->headers->get('X-Causation-ID')   ?: null,
        );
    }

    /**
     * Returns correlation ID in response headers so the caller
     * can reference it when reporting issues or chaining requests.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        try {
            $event->getResponse()->headers->set(
                'X-Correlation-ID',
                CorrelationContext::getCorrelationId()
            );
        } catch (\LogicException) {
            // Context was never initialized — skip header
        }
    }
}
