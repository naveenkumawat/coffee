<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Logger as MonologLogger;
use Psr\Log\LoggerInterface;

class CustomizeFormatter
{
    public function __invoke(LoggerInterface $logger): void
    {
        $monolog = $logger instanceof IlluminateLogger
            ? $logger->getLogger()
            : $logger;

        if (! $monolog instanceof MonologLogger) {
            return;
        }

        foreach ($monolog->getHandlers() as $handler) {
            $handler->setFormatter(new JsonFormatter);
        }
    }
}
