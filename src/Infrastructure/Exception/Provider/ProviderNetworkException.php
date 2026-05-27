<?php

namespace App\Infrastructure\Exception\Provider;

final class ProviderNetworkException extends \RuntimeException
{
    public function __construct(
        ?string $message = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $message ?? 'Email provider network failure.',
            previous: $previous,
        );
    }
}
