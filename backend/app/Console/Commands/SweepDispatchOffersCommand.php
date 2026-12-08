<?php

namespace App\Console\Commands;

use App\Features\Riders\Services\DispatchOfferService;
use Illuminate\Console\Command;

class SweepDispatchOffersCommand extends Command
{
    protected $signature = 'salo:sweep-dispatch-offers';

    protected $description = 'Expire overdue R3 batch offers, escalate building batches, and discover ready orders';

    public function handle(DispatchOfferService $dispatchOfferService): int
    {
        $summary = $dispatchOfferService->runBackupSweep();
        $this->info(json_encode($summary, JSON_UNESCAPED_SLASHES) ?: 'Sweep complete.');

        return self::SUCCESS;
    }
}
