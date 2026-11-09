<?php

namespace App\Console\Commands;

use App\Support\TaxCodeStamper;
use Illuminate\Console\Command;

/**
 * Writes the tax code and rate onto the document lines that have none (FTA plan F4): the documents
 * saved before tax codes were stamped, or by a save that missed the stamp. --all restamps every line
 * with today's rules (after the tax agent changes a setting, before the first VAT return is filed).
 * Runs nightly for the unstamped lines (routes/console.php).
 */
class FtaStampTaxCodes extends Command
{
    protected $signature = 'ej:fta:stamp-tax-codes
        {--all : restamp every line, not only the unstamped ones}
        {--kind=* : only these documents (invoice, salesreturn, bill, purchasereturn, expense)}';

    protected $description = 'Stamp the FTA tax code (SR, ZR, EX, OS, RC, IG) onto the invoice, return, bill and expense lines';

    public function handle(): int
    {
        $kinds = $this->option('kind') ?: array_keys(TaxCodeStamper::DOCUMENTS);
        $unknown = array_diff($kinds, array_keys(TaxCodeStamper::DOCUMENTS));
        if ($unknown !== []) {
            $this->error('Unknown kind: '.implode(', ', $unknown));

            return self::FAILURE;
        }

        foreach ($kinds as $kind) {
            $lines = TaxCodeStamper::stampMissing($kind, (bool) $this->option('all'));
            $this->line(sprintf('%-15s %d line(s) stamped', $kind, $lines));
        }

        return self::SUCCESS;
    }
}
