<?php

namespace Tests\Unit;

use App\Support\Logging\CustomizeFormatter;
use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Tests\TestCase;

class CustomizeFormatterTest extends TestCase
{
    public function test_tap_applies_json_formatter_to_illuminate_logger_handlers(): void
    {
        $handler = new TestHandler;
        $monolog = new MonologLogger('structured');
        $monolog->pushHandler($handler);
        $logger = new IlluminateLogger($monolog);

        (new CustomizeFormatter)->__invoke($logger);

        $this->assertInstanceOf(JsonFormatter::class, $handler->getFormatter());
    }
}
