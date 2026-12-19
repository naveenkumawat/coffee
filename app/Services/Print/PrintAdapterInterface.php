<?php

namespace App\Services\Print;

use App\Models\PrintJob;

interface PrintAdapterInterface
{
    public function send(PrintJob $job): void;
}
