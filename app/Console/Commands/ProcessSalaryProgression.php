<?php

namespace App\Console\Commands;

use App\Services\SalaryScaleService;
use Illuminate\Console\Command;

class ProcessSalaryProgression extends Command
{
    protected $signature = 'salary-scale:process';

    protected $description = 'Move employees onto a revised salary scale once it starts, and apply yearly step increments in each employee\'s increment month';

    public function handle(SalaryScaleService $service): int
    {
        $revised = $service->applyDueRevisions(today());
        $result = $service->processIncrements(today());

        $this->info("Revised pay for {$revised} employees. Incremented {$result['incremented']}; held {$result['held']} (at the top step or acting).");

        return self::SUCCESS;
    }
}
