<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\PartyType;
use App\Support\DailyReportMetals;
use App\Support\VoidedDocument;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\DB;

/** dailyreport.php "Sales" section (tbl_invoice). */
class Sales extends ReportSection
{
    protected static ?string $heading = 'Sales';

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $salestotalamount = 0;
        $salestotalgweight = 0;
        $metaltotal = [];

        $invoices = chronological_order(branch_scope(VoidedDocument::notVoided(DB::table('tbl_invoice'))->whereBetween('date', $range), 'branch', $branch))->get();
        $grams = self::perMetal($branch, $metal) ? DailyReportMetals::documents('tbl_invoice_details', 'invoice_id', $invoices, ['totalgweight' => 'gweight']) : [];
        $split = self::splitMetals($metal, $grams);

        foreach ($invoices as $rowinvoice) {
            $parts = DailyReportMetals::only(DailyReportMetals::column($grams[(int) $rowinvoice->id] ?? [], 'totalgweight'), $metal);
            if ($metal !== null && $parts === []) {
                continue;
            }
            DailyReportMetals::add($metaltotal, $parts);

            $salestotalamount += ((float) $rowinvoice->total * (float) $rowinvoice->exchangerate);
            $salestotalgweight += (float) $rowinvoice->totalgweight;

            $paidamount = (float) DB::table('tbl_transaction_currency')->where('invoiceidpaid', $rowinvoice->id)->sum('amount');

            $items = '';
            foreach (DB::table('tbl_invoice_details')->where('invoice_id', $rowinvoice->id)->groupBy('item_id')->get() as $rowinvoicedetails) {
                $items = $items === '' ? (string) $rowinvoicedetails->description : $items.', '.$rowinvoicedetails->description;
            }

            $partytype = DB::table('tbl_party')->where('id', $rowinvoice->party)->value('type');

            $rows[] = [
                '_id' => (int) $rowinvoice->id,
                'id' => self::bold((string) $rowinvoice->id),
                'party' => self::bold(e((string) fetchpartyname($rowinvoice->party))),
                // legacy: an "Online" badge next to the party name; now every party type gets one
                'type' => (int) $partytype > 0 ? PartyType::name($partytype) : null,
                '_type' => (int) $partytype,
                'gweight' => $split ? self::metalWeight($parts) : self::weight($rowinvoice->totalgweight),
                'items' => e((string) $items),
                'amount' => self::money($rowinvoice->total, $rowinvoice->currency),
                'balance' => self::bold(self::money((float) $rowinvoice->total - $paidamount, $rowinvoice->currency)),
            ];
        }

        $rows[] = [
            '_total' => true,
            'gweight' => self::bold($split ? self::metalWeight($metaltotal) : self::weight($salestotalgweight)),
            'amount' => self::bold(self::baseMoney($salestotalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('id', 'Invoice #'),
            self::cell('party', 'Party'),
            TextColumn::make('type')->label('')->badge()->color(fn ($record) => PartyType::color($record['_type'] ?? null)),
            self::cell('gweight', 'Gross Weight'),
            self::cell('items', 'Items')->wrap(),
            self::cell('amount', 'Amount'),
            self::cell('balance', 'Balance'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            // legacy Print button -> the classic print view (no Filament print page yet)
            self::open('Print', fn (array $record) => url('/admin/print/invoice/'.$record['_id']), newTab: true),
            self::open('View', fn (array $record) => InvoiceResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => InvoiceResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
