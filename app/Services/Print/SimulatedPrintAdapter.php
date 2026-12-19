<?php

namespace App\Services\Print;

use App\Models\PrintJob;
use RuntimeException;

class SimulatedPrintAdapter implements PrintAdapterInterface
{
    public function send(PrintJob $job): void
    {
        $payload = $job->payload ?? [];

        if (($payload['simulate_failure'] ?? false) === true) {
            throw new RuntimeException('Simulated printer failure.');
        }
    }
}
