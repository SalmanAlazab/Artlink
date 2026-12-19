<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;

/**
 * Laravel logging tap attaching RedactSensitiveProcessor to Monolog channels.
 */
final class ConfigureStructuredLogger
{
    public function __invoke(Logger $logger): void
    {
        $processor = new RedactSensitiveProcessor();
        foreach ($logger->getHandlers() as $handler) {
            if (method_exists($handler, 'pushProcessor')) {
                $handler->pushProcessor($processor);
            }
        }
    }
}
