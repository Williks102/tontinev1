<?php

namespace App\Console\Commands;

use App\Services\CycleService;
use Illuminate\Console\Command;

class CloseDueCycles extends Command
{
    protected $signature = 'bubbles:close-due';

    protected $description = 'Clôture les tours de bulle arrivés à échéance et verse les cagnottes (idempotent)';

    public function handle(CycleService $cycles): int
    {
        $this->info($cycles->closeAllDue().' tour(s) clôturé(s).');

        return self::SUCCESS;
    }
}
