<?php

namespace App\Filament\Pages\Barcodes;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Filament replacement for barcodeitemsshow.php (BarcodeitemsshowController) and,
 * with ?variant=1, barcodeitemsshow1.php (Barcodeitemsshow1Controller) — the page
 * every barcode-creating form redirects to after saving: the barcodes of one
 * bill / exchange / opening / sales return, grouped by document line, with the
 * per-row fields the legacy page let the operator correct and the Zebra label
 * printing of includes/barcodeprintingsetup.php.
 *
 * Legacy rules reproduced 1:1:
 *  - ?type= resolves the document table exactly like the legacy resolveType()
 *    (1/11 bill, 3/33 exchange, 4/44 opening, 7/77 sales return — ?variant=1 has
 *    no sales return, just like barcodeitemsshow1.php);
 *  - validatepermission($sessionbranch, $document->branch) before anything is shown;
 *  - groups are the distinct in_ref_details_id of tbl_item_barcode for that
 *    in_type + in_ref_id, each with the line's own gweight next to the sum of its
 *    barcodes' gweight;
 *  - a barcode whose available = 1 is read-only (legacy tabindex='-1' readonly);
 *  - Save = BarcodeitemsshowController::store(): one tbl_location_change batch for
 *    the whole click (max(batch) + 1), a row per changed location, then
 *    gweight / gweighttag / remarks / location and finally pweight = gweight * purity.
 *    ?variant=1 saves gweight (+ pweight) only, like Barcodeitemsshow1Controller::store;
 *  - after saving, the legacy redirected to the document list of that type.
 *  - the legacy "Gross Weight" input copied its value into "Gross Weight Tag" on
 *    change; that is what the small script at the bottom of the view does.
 */
class PrintBatch extends Page
{
    use ReportsLedgerRefusal;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Barcode Items View';

    protected static ?string $slug = 'barcodes/print-batch';

    protected string $view = 'filament.pages.barcodes.print-batch';

    /** Legacy resolveType(): ?type= => [document table, label, document list route]. */
    public const TYPES = [
        1 => ['tbl_bill', 'Bill', 'bills'],
        11 => ['tbl_bill', 'Bill', 'bills'],
        3 => ['tbl_exchange_metal', 'Exchange', 'exchanges'],
        33 => ['tbl_exchange_metal', 'Exchange', 'exchanges'],
        4 => ['tbl_opening', 'Opening', 'openings'],
        44 => ['tbl_opening', 'Opening', 'openings'],
        7 => ['tbl_sales_return', 'Sales Return', 'sales-returns'],
        77 => ['tbl_sales_return', 'Sales Return', 'sales-returns'],
    ];

    /** The classic page each document list lived at (fallback + parity reference). */
    public const LIST_URLS = [
        'bills' => '/viewbills',
        'exchanges' => '/viewexchangesem',
        'openings' => '/viewopeningsm',
        'sales-returns' => '/viewsalesreturns',
    ];

    #[Url(as: 'type')]
    public ?int $type = 0;

    #[Url(as: 'id')]
    public ?int $recordId = 0;

    /** ?variant=1 = barcodeitemsshow1.php (gross weight only). */
    #[Url(as: 'variant')]
    public ?int $variant = null;

    /** Editable state, keyed by tbl_item_barcode.id. */
    public array $rows = [];

    protected ?object $document = null;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $groupCache = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['barcodeitemsshow', 'barcodeitemsshow1', 'viewbarcodes']);
    }

    public function isVariant(): bool
    {
        return (int) $this->variant === 1;
    }

    /** barcodeitemsshow1.php knew no sales return. */
    protected function typeMap(): array
    {
        $types = self::TYPES;

        if ($this->isVariant()) {
            unset($types[7], $types[77]);
        }

        return $types;
    }

    public function documentTable(): ?string
    {
        return $this->typeMap()[(int) $this->type][0] ?? null;
    }

    public function documentLabel(): ?string
    {
        return $this->typeMap()[(int) $this->type][1] ?? null;
    }

    public function document(): ?object
    {
        if ($this->document !== null) {
            return $this->document;
        }

        $table = $this->documentTable();

        return $this->document = $table
            ? DB::table($table)->where('id', (int) $this->recordId)->first()
            : null;
    }

    public function getTitle(): string
    {
        return 'Barcode Items View';
    }

    public function getSubheading(): ?string
    {
        $document = $this->document();

        if (! $document) {
            return null;
        }

        return $this->documentLabel().' #'.$document->id.' · '.date('d/m/Y', strtotime((string) $document->date));
    }

    public function mount(): void
    {
        // legacy validatepermission($sessionbranch, $rowbasedontype->branch)
        validatepermission(Legacy::sessionBranch(), $this->document()->branch ?? null);

        $this->fillRows();
    }

    protected function fillRows(): void
    {
        $this->rows = [];

        foreach ($this->barcodes() as $row) {
            $this->rows[(int) $row->id] = [
                'gweight' => (string) $row->gweight,
                'gweighttag' => (string) $row->gweighttag,
                'remarks' => (string) $row->remarks,
                'location' => (int) $row->location,
            ];
        }
    }

    /** Every barcode of this document, in id order. */
    protected function barcodes()
    {
        return DB::table('tbl_item_barcode')
            ->where('in_type', (int) $this->type)
            ->where('in_ref_id', (int) $this->recordId)
            ->orderBy('id')
            ->get();
    }

    /**
     * The legacy per-line groups: distinct in_ref_details_id, each with its rows,
     * the line's own gweight and the live sum of the rows' gweight.
     *
     * @return array<int, array<string, mixed>>
     */
    public function groups(): array
    {
        if ($this->groupCache !== null) {
            return $this->groupCache;
        }

        $table = $this->documentTable();

        $detailIds = DB::table('tbl_item_barcode')
            ->where('in_type', (int) $this->type)
            ->where('in_ref_id', (int) $this->recordId)
            ->distinct()
            ->pluck('in_ref_details_id');

        $groups = [];

        foreach ($detailIds as $detailId) {
            $count = 0;
            $tgweight = 0.0;
            $rows = [];

            $subdetails = DB::table('tbl_item_barcode')
                ->where('in_type', (int) $this->type)
                ->where('in_ref_id', (int) $this->recordId)
                ->where('in_ref_details_id', $detailId)
                ->orderBy('id')
                ->get();

            foreach ($subdetails as $sub) {
                $item = DB::table('tbl_item')->where('id', $sub->item_id)->first();

                $count++;
                // legacy summed the DB gweight; the page's JavaScript then re-summed the
                // inputs on every change — so the live state is the faithful total.
                $tgweight += (float) ($this->rows[(int) $sub->id]['gweight'] ?? $sub->gweight);

                $rows[] = [
                    'id' => (int) $sub->id,
                    'count' => $count,
                    'barcode' => (string) $sub->barcode,
                    'description' => (string) $sub->description,
                    'item_code' => (string) ($item->item_code ?? ''),
                    'karat' => (string) ($item->karat ?? ''),
                    'locationcode' => (string) (fetchlocationcode($sub->location) ?? ''),
                    'readonly' => (int) $sub->available === 1,
                ];
            }

            $detail = ($table && $detailId)
                ? DB::table($table.'_details')->where('id', $detailId)->first()
                : null;

            $groups[] = [
                'detail_id' => (int) $detailId,
                'rows' => $rows,
                'tgweight' => $tgweight,
                'detailgweight' => $detail->gweight ?? '',
            ];
        }

        return $this->groupCache = $groups;
    }

    /** Invalidate the cached groups whenever a bound input changes (totals follow). */
    public function updated(?string $property = null, mixed $value = null): void
    {
        $this->groupCache = null;
    }

    public function locationOptions(): array
    {
        return [0 => 'Select Location'] + LegacyOptions::locations();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->action('save'),
            Action::make('documents')
                ->label($this->documentLabel() ? $this->documentLabel().'s' : 'Documents')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => $this->documentListUrl())
                ->visible(fn (): bool => $this->documentTable() !== null),
        ];
    }

    /** The legacy redirect target of Save. */
    public function documentListUrl(): string
    {
        $key = $this->typeMap()[(int) $this->type][2] ?? null;

        $resource = match ($key) {
            'bills' => BillResource::class,
            'exchanges' => ExchangeMetalResource::class,
            'openings' => OpeningResource::class,
            'sales-returns' => SalesReturnResource::class,
            default => null,
        };

        if ($resource !== null && array_key_exists('index', $resource::getPages())) {
            return $resource::getUrl('index');
        }

        return url(self::LIST_URLS[$key] ?? '/');
    }

    /** BarcodeitemsshowController::store / Barcodeitemsshow1Controller::store. */
    public function save(): void
    {
        // legacy validatepermission($sessionbranch, $rowbasedontype->branch)
        validatepermission(Legacy::sessionBranch(), $this->document()->branch ?? null);

        $state = $this->rows;
        $variant = $this->isVariant();
        $userid = Legacy::userId();

        // never let a read-only (already sold) barcode be written, like the legacy readonly inputs
        $locked = DB::table('tbl_item_barcode')
            ->where('in_type', (int) $this->type)
            ->where('in_ref_id', (int) $this->recordId)
            ->where('available', 1)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // gold ledger (README "Gold ledger"): the pieces' gross weights split the document's making, so the
        // document is reposted
        $ledgerType = match ($this->documentTable()) {
            'tbl_bill' => SourceType::BILL,
            'tbl_exchange_metal' => SourceType::EXCHANGE,
            'tbl_sales_return' => SourceType::SALES_RETURN,
            'tbl_opening' => SourceType::OPENING,
            default => null,
        };
        $documentId = (int) $this->recordId;

        DB::transaction(function () use ($state, $variant, $userid, $locked, $ledgerType, $documentId) {
            $batch = 1;

            if (! $variant) {
                $rowbatch = DB::table('tbl_location_change')->orderByDesc('batch')->limit(1)->first();
                if ($rowbatch) {
                    $batch = (int) $rowbatch->batch + 1;
                }
            }

            foreach ($state as $id => $values) {
                $id = (int) $id;

                if ($id === 0) {
                    continue;
                }

                // The legacy inputs of a sold barcode were readonly; a browser still
                // posted their (unchanged) values, so only the pweight recomputation
                // below applied to them.
                if (in_array($id, $locked, true)) {
                    DB::table('tbl_item_barcode')->where('id', $id)->update([
                        'pweight' => DB::raw('gweight * purity'),
                    ]);

                    continue;
                }

                if ($variant) {
                    DB::table('tbl_item_barcode')->where('id', $id)->update([
                        'gweight' => $values['gweight'] ?? 0,
                    ]);
                } else {
                    $newlocation = (int) ($values['location'] ?? 0);

                    $rowoldlocation = DB::table('tbl_item_barcode')->where('id', $id)->first();

                    if (($rowoldlocation->location ?? null) != $newlocation) {
                        DB::table('tbl_location_change')->insert([
                            'batch' => $batch,
                            'date' => date('Y-m-d'),
                            'barcode' => $id,
                            'from_location' => $rowoldlocation->location ?? null,
                            'to_location' => $newlocation,
                            'creator' => $userid,
                        ]);
                    }

                    DB::table('tbl_item_barcode')->where('id', $id)->update([
                        'gweight' => $values['gweight'] ?? 0,
                        'gweighttag' => $values['gweighttag'] ?? 0,
                        'remarks' => $values['remarks'] ?? '',
                        'location' => $newlocation,
                    ]);
                }

                DB::table('tbl_item_barcode')->where('id', $id)->update([
                    'pweight' => DB::raw('gweight * purity'),
                ]);
            }

            if (! $variant) {
                recordLocationChangeAudit($batch, 'Added', $userid);
            }

            if ($ledgerType !== null) {
                GoldLedger::sync($ledgerType, $documentId); // gold ledger (README "Gold ledger")
            }
        });

        Notification::make()->success()->title('Barcode items saved')->send();

        // legacy: redirect($url) — the document list of this type
        $this->redirect($this->documentListUrl(), navigate: false);
    }
}
