<?php

namespace App\Infrastructure\Message\Handler;

use App\Infrastructure\Message\SendSequenceEmailMessage;
use App\Infrastructure\Rollout\CanaryOrchestrationRouter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SendSequenceEmailMessageHandler
{
    public function __construct(
        private readonly CanaryOrchestrationRouter $router,
    ) {}

    public function __invoke(SendSequenceEmailMessage $message): void
    {
        $this->router->route($message);
    }
}
