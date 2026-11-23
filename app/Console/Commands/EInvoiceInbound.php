<?php

namespace App\Console\Commands;

use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\ProviderException;
use Illuminate\Console\Command;

/**
 * E-invoicing W3: fetch received supplier e-invoices from the provider (App\Services\EInvoice\Inbound\InboundSync).
 * Scheduled every 15 minutes in routes/console.php while e-invoicing is on and the provider is set up; the
 * "Fetch now" button runs the same sync.
 */
class EInvoiceInbound extends Command
{
    protected $signature = 'ej:einvoice:inbound';

    protected $description = 'Fetch received supplier e-invoices from the e-invoicing provider';

    public function handle(): int
    {
        try {
            $sync = new InboundSync;
        } catch (ProviderException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $result = $sync->run(fn (int $page, array $counts) => $this->line('Page '.$page.': '.$counts['new'].' new, '.$counts['updated'].' updated so far.'));

        $this->info(sprintf('%s: %d new, %d updated, %d unchanged, %d from unknown suppliers, %d page(s).',
            $sync->provider()->label(), $result['new'], $result['updated'], $result['unchanged'], $result['unknown_suppliers'], $result['pages']));
        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }
        if ($result['error'] !== null) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
