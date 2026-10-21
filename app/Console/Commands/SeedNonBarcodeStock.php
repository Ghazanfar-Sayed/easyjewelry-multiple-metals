<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dev-only fixture: non-barcoded stock to exercise "Revalue Non-Barcoded Metal" by hand.
 *
 * The seeders create items but no stock, and nothing in the development database holds
 * non-barcoded stock at all — so `/metalrevaluationnonbarcode` loads an empty grid and the
 * Branch Stock / Balance Sheet making figures have nothing to show. This writes both halves of
 * what those two need:
 *
 *  - `tbl_item_nonbarcode` rows, which are the balance the revaluation page reads and writes.
 *    The FIRST item deliberately gets TWO rows at different rates, because that is what the
 *    legacy signed-delta rule produces in real data: it exercises the weighted-average "Unit
 *    Making" the grid shows, and the uniform-rate invariant that posting then establishes.
 *  - one `tbl_opening_details` row per item, because the reports derive their weight from the
 *    eleven transaction tables through fetchavailabilitynonbarcodes(), not from the balance
 *    table. The helper does not join the document header, so a bare detail row is enough. Its
 *    weight matches the balance row's so the two families agree.
 *
 * Everything carries the PNLGUIDE-style marker reference so it can be removed again.
 *
 *   php artisan ej:seed-nonbarcode-stock [--branch=1] [--items=3] [--remove]
 */
class SeedNonBarcodeStock extends Command
{
    protected $signature = 'ej:seed-nonbarcode-stock
        {--branch=1 : branch the demo stock belongs to}
        {--items=3 : how many barcodeable = 2 items to give stock to}
        {--remove : only delete a previous run, write nothing}';

    protected $description = 'Dev fixture: give non-barcoded items some stock (and a making rate) in one branch';

    /** Marker so a run can be found and removed again. */
    public const REF = 'NB-STOCK-FIXTURE';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run in production: this writes demo stock.');

            return self::FAILURE;
        }

        $branch = (int) $this->option('branch');
        $wanted = max(1, (int) $this->option('items'));

        $this->remove($branch);

        if ($this->option('remove')) {
            $this->info('Removed the previous fixture run.');

            return self::SUCCESS;
        }

        $items = DB::table('tbl_item')->where('barcodeable', 2)->orderBy('item_code')
            ->limit($wanted)->get(['id', 'item_code', 'actual_purity']);

        if ($items->isEmpty()) {
            $this->error('No barcodeable = 2 items exist — run the item seeder first.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($items, $branch) {
            foreach ($items as $i => $item) {
                $purity = (float) $item->actual_purity ?: 0.92;

                // the first item is held in TWO rows at different rates, as the legacy
                // signed-delta rule produces: 30 g at 8.00 + 20 g at 10.00 = 50 g worth 440.00,
                // a weighted average of 8.80
                $rows = $i === 0
                    ? [[3, 30.000, 8.00], [2, 20.000, 10.00]]
                    : [[5, 50.000, 8.50 + $i]];

                foreach ($rows as [$qty, $gweight, $rate]) {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => (int) $item->id,
                        'rem_qty' => $qty,
                        'rem_gweight' => $gweight,
                        'rem_pweight' => round($gweight * $purity, 3),
                        'unitmaking' => $rate,
                        'branch' => $branch,
                    ]);
                }

                $gweight = array_sum(array_column($rows, 1));
                $making = array_sum(array_map(fn ($r) => $r[1] * $r[2], $rows));

                // so the reports, which derive weight from the transaction tables, see it too
                DB::table('tbl_opening_details')->insert([
                    'opening_id' => 0,
                    'item_id' => (int) $item->id,
                    'description' => self::REF,
                    'purity' => $purity,
                    'quantity' => array_sum(array_column($rows, 0)),
                    'gweight' => $gweight,
                    'pweight' => round($gweight * $purity, 3),
                    'unitmaking' => $gweight == 0.0 ? 0 : round($making / $gweight, 2),
                    'totalmaking' => $making,
                    'branch' => $branch,
                ]);

                $this->line(sprintf(
                    '  %-14s %7.3f g  making %9.2f  rate %6.2f  (%d balance row%s)',
                    $item->item_code, $gweight, $making,
                    $gweight == 0.0 ? 0 : $making / $gweight,
                    count($rows), count($rows) === 1 ? '' : 's'
                ));
            }
        });

        $this->info($items->count().' non-barcoded item(s) given stock in branch '.$branch.'.');
        $this->line('Load it at /metalrevaluationnonbarcode?branch='.$branch.'&loaded=1');

        return self::SUCCESS;
    }

    /** Only ever removes what this command wrote. */
    protected function remove(int $branch): void
    {
        $itemIds = DB::table('tbl_opening_details')
            ->where('description', self::REF)->where('branch', $branch)
            ->pluck('item_id')->unique()->all();

        if ($itemIds !== []) {
            DB::table('tbl_item_nonbarcode')->whereIn('item_id', $itemIds)->where('branch', $branch)->delete();
        }

        DB::table('tbl_opening_details')->where('description', self::REF)->where('branch', $branch)->delete();
    }
}
