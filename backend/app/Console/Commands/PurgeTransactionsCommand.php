<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use Illuminate\Console\Command;

class PurgeTransactionsCommand extends Command
{
    protected $signature = 'transactions:purge';

    protected $description = 'Force-delete transactions soft-deleted more than 30 days ago';

    public function handle(): int
    {
        $count = Transaction::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays(30))
            ->forceDelete();

        $this->info("Purged {$count} transaction(s).");

        return self::SUCCESS;
    }
}
