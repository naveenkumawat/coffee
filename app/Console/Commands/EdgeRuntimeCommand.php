<?php

namespace App\Console\Commands;

use App\Services\Edge\EdgeRuntimeService;
use Illuminate\Console\Command;

class EdgeRuntimeCommand extends Command
{
    protected $signature = 'edge:runtime {--path= : SQLite file for the local node} {--status : Print pending count only}';

    protected $description = 'Boot the independent local edge SQLite runtime (not a 5-day field certification).';

    public function handle(EdgeRuntimeService $runtime): int
    {
        $path = $runtime->boot($this->option('path') ?: null);
        $pending = count($runtime->pending());
        $this->info('Edge runtime sqlite: '.$path);
        $this->info('Pending events: '.$pending);

        return self::SUCCESS;
    }
}
