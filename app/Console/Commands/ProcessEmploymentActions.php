<?php

namespace App\Console\Commands;

use App\Services\EmploymentActionService;
use App\Services\PositionAccessService;
use Illuminate\Console\Command;

class ProcessEmploymentActions extends Command
{
    protected $signature = 'employment-actions:process';

    protected $description = 'Apply approved employment actions that start today and end acting appointments and suspensions that have finished';

    public function handle(EmploymentActionService $service, PositionAccessService $access): int
    {
        $result = $service->processDue();
        $access->syncAll();
        $access->createMissingLogins();

        $this->info("Applied {$result['applied']} and ended {$result['reverted']} employment actions.");

        return self::SUCCESS;
    }
}
