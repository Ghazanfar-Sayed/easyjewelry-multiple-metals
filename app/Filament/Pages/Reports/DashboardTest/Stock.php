<?php

namespace App\Filament\Pages\Reports\DashboardTest;

use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\DB;

/**
 * dashboardtest.php stock pane: available barcodes per barcodeable item (1) and
 * the remaining non-barcode stock (2).
 *
 * Legacy quirk reproduced: an item whose "barcodeable" is neither 1 nor 2 keeps
 * the previous item's sums, because the legacy loop never reset $rowsubdetails.
 */
class Stock extends Pane
{
    protected static ?string $heading = 'Stock';

    public static function rows(): array
    {
        $rows = [];
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;
        $rowsubdetails = null;

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            $barcodeable = (int) $rowitem->barcodeable;

            if ($barcodeable === 1) {
                $rowsubdetails = branch_scope(DB::table('tbl_item_barcode')->where('available', 0), 'branch', Legacy::sessionBranch())
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();
            } elseif ($barcodeable === 2) {
                $rowsubdetails = branch_scope(DB::table('tbl_item_nonbarcode'), 'branch', Legacy::sessionBranch())
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(rem_pweight) as tpweight, sum(rem_gweight) as tgweight, sum(rem_qty) as tquantity')
                    ->first();
            }

            $quantity = (float) ($rowsubdetails->tquantity ?? 0);
            $gweight = (float) ($rowsubdetails->tgweight ?? 0);
            $pweight = (float) ($rowsubdetails->tpweight ?? 0);

            $rows[] = [
                '_id' => $barcodeable === 1 ? (int) $rowitem->id : null,
                'code' => e((string) $rowitem->item_code),
                'quantity' => e((string) $quantity).' <b>Pc(s)</b>',
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'status' => str_contains((string) checkbarcodingstatusbyitemid($rowitem->id), 'In-complete') ? 'In-complete' : 'Complete',
            ];

            $tquantity += $quantity;
            $tgweight += $gweight;
            $tpweight += $pweight;
        }

        // legacy <tfoot>
        $rows[] = [
            '_id' => null,
            'code' => '',
            'quantity' => self::bold(e((string) $tquantity).' <b>Pc(s)</b>'),
            'gweight' => self::bold(self::weight($tgweight)),
            'pweight' => self::bold(self::weight($tpweight)),
            'status' => null,
        ];

        return $rows;
    }

    public function paneColumns(): array
    {
        return [
            self::cell('code', 'Item Code'),
            self::cell('quantity', 'Quantity'),
            self::cell('gweight', 'G.Weight'),
            self::cell('pweight', 'P.Weight'),
            TextColumn::make('status')->label('Barcoding Status')->badge()
                ->color(fn ($state) => $state === 'Complete' ? 'success' : 'danger'),
        ];
    }

    protected function paneRowActions(): array
    {
        return [
            // legacy: the eye button existed only for barcodeable items
            Action::make('barcodes')
                ->label('Barcodes')
                ->icon(Heroicon::OutlinedEye)
                ->color('info')
                ->url(fn (array $record) => \App\Filament\Resources\Barcodes\BarcodeResource::getUrl('index', ['filters' => ['item_id' => ['value' => $record['_id']]]]))
                ->visible(fn (array $record) => ($record['_id'] ?? null) !== null),
        ];
    }
}
