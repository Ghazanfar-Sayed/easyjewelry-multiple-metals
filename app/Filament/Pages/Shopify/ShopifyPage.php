<?php

namespace App\Filament\Pages\Shopify;

use App\Services\ShopifyService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnitEnum;

/**
 * Base class of the legacy "Shopify" pages (shopifytobeadded.php, shopifyactive.php,
 * shopifyinvalid.php, shopifydraft.php, shopifyinvalid1.php, shopifysold.php,
 * shopifypricecheck.php, shopifypricechange*.php, shopifysyncinventory.php,
 * shopifyproductupdate.php, shopifyproductupload.php).
 *
 * All of them compared tbl_item_barcode with the live catalogue, so the shared
 * pieces live here:
 *
 *  - products(): shopifyapicall('products.json') wrapped so a network / API
 *    failure shows a notification (and an empty-state message) instead of an
 *    exception page, like the ported controllers which swallowed the error;
 *  - barcodeRow() / karatMetafield() / truncate(): the page-level helpers the
 *    legacy files repeated verbatim;
 *  - cachedRows(): the computed rows of a page are kept in the cache for five
 *    minutes so Filament's pagination / sorting / search do not re-download the
 *    whole catalogue on every Livewire request (the "Refresh from Shopify"
 *    header action clears it). The legacy pages fetched on every page load;
 *    this is a deliberate deviation.
 */
abstract class ShopifyPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Shopify';

    /** How long the computed rows of a page stay in the cache. */
    protected const CACHE_SECONDS = 300;

    /** Set when a remote call failed; shown as the table's empty state. */
    public ?string $apiError = null;

    /** The page content is the table unless the page adds a filter form. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [$this->refreshAction()];
    }

    /** Drops the cached rows of this page and re-reads the live catalogue. */
    protected function refreshAction(): Action
    {
        return Action::make('refresh')
            ->label('Refresh from Shopify')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->action(function (): void {
                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                Notification::make()->success()->title('Reloading the Shopify catalogue')->send();
            });
    }

    // ---------------------------------------------------------------- remote catalogue

    /**
     * Port of the "$products = shopifyapicall('products.json')" line every legacy
     * Shopify page started with. Returns the products of the live store; on a
     * network / API failure it returns an empty list and records the reason.
     *
     * @return array<int, object>
     */
    protected function products(string $query = 'products.json'): array
    {
        try {
            $products = shopifyapicall($query)->products ?? [];
        } catch (Throwable $e) {
            report($e);
            $this->fail('The Shopify catalogue could not be read: '.$e->getMessage());

            return [];
        }

        if ($products === []) {
            $this->fail('Shopify returned no products. A network or API error is logged in storage/logs/laravel.log.', false);
        }

        return $products;
    }

    /** Remembers a remote failure and notifies the user instead of throwing. */
    protected function fail(string $message, bool $danger = true): void
    {
        $this->apiError = $message;

        $notification = Notification::make()->title('Shopify')->body($message);
        $danger ? $notification->danger() : $notification->warning();
        $notification->send();
    }

    /**
     * GET products/{id}/metafields.json and return the custom.karat value
     * ("" when missing or on error) — the legacy per-page metafield lookup.
     */
    protected function karatMetafield(int|string $productId): string
    {
        try {
            $metafields_data = app(ShopifyService::class)->get('products/'.$productId.'/metafields.json')->json();
        } catch (Throwable $e) {
            $metafields_data = null;
        }

        $karat = '';
        if (! empty($metafields_data['metafields'])) {
            foreach ($metafields_data['metafields'] as $metafield) {
                if (($metafield['namespace'] ?? null) === 'custom' && ($metafield['key'] ?? null) === 'karat') {
                    $karat = (string) $metafield['value'];
                    break;
                }
            }
        }

        return $karat;
    }

    /**
     * Legacy updateVariantPrice() of shopifypricechange*.php: PUT variants/{id}.json,
     * retrying up to 5 times on HTTP 429 and giving up on any other error. Every
     * failure is collected in $messages instead of being echoed / thrown.
     *
     * @param  array<int, string>  $messages
     */
    protected function updateVariantPrice(int|string|null $variantId, float|int|string $newPrice, array &$messages): bool
    {
        $payload = [
            'variant' => [
                'id' => $variantId,
                'price' => $newPrice,
            ],
        ];

        $retryCount = 0;
        $maxRetries = 5; // Retry up to 5 times
        $success = false;

        do {
            try {
                $response = app(ShopifyService::class)->put('variants/'.$variantId.'.json', $payload);
            } catch (Throwable $e) {
                report($e);
                $messages[] = 'cURL Error: '.$e->getMessage();

                return false;
            }

            $httpCode = $response->status();

            if ($httpCode == 200) {
                $success = true;
            } elseif ($httpCode == 429) {
                // Too Many Requests - wait and retry
                $retryCount++;
                $messages[] = "Rate limit hit. Retrying in 1 second (attempt $retryCount)...";
                sleep(1);
            } else {
                $decodedResponse = json_decode($response->body(), true);
                if (isset($decodedResponse['errors'])) {
                    $messages[] = "Error updating variant $variantId: ".json_encode($decodedResponse['errors']);
                } else {
                    $messages[] = "Unexpected HTTP code $httpCode for variant $variantId.";
                }

                return false;
            }
        } while (! $success && $retryCount < $maxRetries);

        if (! $success) {
            $messages[] = "Failed to update variant $variantId after $maxRetries retries.";

            return false;
        }

        return true;
    }

    /** The outcome of a write action as a notification (never an exception page). */
    protected function reportOutcome(string $title, int $done, int $failed, array $messages): void
    {
        $body = $done.' variant(s) updated, '.$failed.' failed.';

        if ($messages !== []) {
            $body .= "\n".implode("\n", array_slice($messages, 0, 10));

            if (count($messages) > 10) {
                $body .= "\n… ".(count($messages) - 10).' more (see storage/logs/laravel.log).';
            }
        }

        $notification = Notification::make()->title($title)->body($body);
        $failed === 0 ? $notification->success() : $notification->warning();
        $notification->persistent()->send();
    }

    /** Legacy "select * from tbl_item_barcode where barcode=<sku>" (numeric comparison; non-numeric SKUs never matched). */
    protected function barcodeRow(string $sku): ?object
    {
        if ($sku === '' || ! is_numeric($sku)) {
            return null;
        }

        return DB::table('tbl_item_barcode')->where('barcode', $sku + 0)->first();
    }

    /** Legacy page-level truncate(): intval($number * 10^decimals) / 10^decimals. */
    protected function truncate(float $number, int $decimals = 2): float
    {
        $factor = pow(10, $decimals);

        return intval($number * $factor) / $factor;
    }

    /** https://admin.shopify.com/store/<store>/products/<id> — the legacy Edit/Fix/Complete buttons. */
    public static function adminProductUrl(int|string|null $productId): string
    {
        return 'https://admin.shopify.com/store/'.(string) config('legacy.shopify.store_id').'/products/'.(string) $productId;
    }

    // ---------------------------------------------------------------- row cache

    protected function cacheKey(string $suffix = ''): string
    {
        return 'filament.shopify.'.str_replace('\\', '.', static::class).($suffix === '' ? '' : '.'.md5($suffix));
    }

    /**
     * The rows of this page, cached for CACHE_SECONDS (never cached when a
     * remote call failed, so a retry re-reads the store).
     *
     * @param  callable(): array<int, array<string, mixed>>  $build
     * @return array<int, array<string, mixed>>
     */
    protected function cachedRows(string $variant, callable $build): array
    {
        $key = $this->cacheKey($variant);

        $rows = Cache::get($key);

        if (is_array($rows)) {
            return $rows;
        }

        $rows = $build();

        if ($this->apiError === null) {
            Cache::put($key, $rows, static::CACHE_SECONDS);
        }

        return $rows;
    }

    /**
     * Filament applies neither pagination nor searching to a `records()` array, so
     * the legacy DataTables paging / search box is reproduced here: the rows are
     * filtered over $searchKeys and sliced into the paginator Filament expects.
     *
     * Array keys are preserved, so a row keeps the same record key (and therefore
     * the same row actions) whichever page it lands on.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $searchKeys
     */
    protected function paginateRows(array $rows, int|string $page, int|string $perPage, ?string $search, array $searchKeys): LengthAwarePaginator
    {
        if (filled($search) && $searchKeys !== []) {
            $needle = mb_strtolower((string) $search);

            $rows = array_filter($rows, function (array $row) use ($needle, $searchKeys): bool {
                foreach ($searchKeys as $key) {
                    if (str_contains(mb_strtolower((string) ($row[$key] ?? '')), $needle)) {
                        return true;
                    }
                }

                return false;
            });
        }

        $total = count($rows);
        $perPage = ($perPage === 'all') ? max($total, 1) : max((int) $perPage, 1);
        $page = max((int) $page, 1);

        return new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage, preserve_keys: true),
            $total,
            $perPage,
            $page,
        );
    }

    /** "Refresh from Shopify": drop the default variant plus the ones the page declares. */
    protected function forgetCachedRows(): void
    {
        Cache::forget($this->cacheKey());

        foreach ($this->cacheVariants() as $variant) {
            Cache::forget($this->cacheKey($variant));
        }
    }

    /** Filtered pages list the cache variants that "Refresh" must drop. */
    protected function cacheVariants(): array
    {
        return [];
    }

    // ---------------------------------------------------------------- legacy cell helpers

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

    /**
     * A legacy <span class="badge badge-*"> cell rendered as a Filament badge
     * (the AdminLTE classes have no styling in the new panel, so the badge text
     * is stored in the row and the colour is decided here).
     *
     * @param  array<string, string>  $colors  badge text => Filament colour
     */
    public static function badgeCell(string $name, string $label, array $colors = [], string $default = 'danger'): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->badge()
            ->wrap()
            ->placeholder('')
            ->color(fn ($state) => $colors[(string) $state] ?? $default);
    }

    /** The legacy "Status" column: every Shopify page only ever printed one of these. */
    public static function statusCell(string $name = 'status', string $label = 'Status'): TextColumn
    {
        return self::badgeCell($name, $label, ['Active' => 'success', 'Draft' => 'warning', 'Complete' => 'success', 'In complete' => 'warning']);
    }

    /**
     * The legacy pages built a positional $cells array and printed one <td> per
     * entry, so a branch that produced fewer cells shifted every following value
     * one column to the left (e.g. the Shopify title landed in "G.Weight Tag").
     * Combining the cells with the column keys in order reproduces that exactly.
     *
     * @param  array<int, string>  $keys
     * @param  array<int, string|null>  $cells
     * @return array<string, string|null>
     */
    public static function mapCells(array $keys, array $cells): array
    {
        $row = array_fill_keys($keys, null);

        foreach (array_values($cells) as $i => $value) {
            if (! isset($keys[$i])) {
                break;
            }

            $row[$keys[$i]] = ((string) $value === '') ? null : $value;
        }

        return $row;
    }
}
