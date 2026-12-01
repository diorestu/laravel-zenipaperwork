<?php

namespace App\Console\Commands;

use App\Services\MouService;
use Illuminate\Console\Command;

class ProcessMouInvoices extends Command
{
    protected $signature = 'mous:generate-invoices';
    protected $description = 'Generate scheduled invoices for approved MoUs whose billing period has arrived';

    public function handle(MouService $service): int
    {
        $count = $service->generateDueInvoices();

        $this->info("Generated {$count} MoU period invoice(s).");

        return Command::SUCCESS;
    }
}
