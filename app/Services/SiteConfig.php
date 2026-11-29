<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Port of config/main.php: the single row of tbl_config plus the constants
 * that used to be defined as PHP globals ($company_name, $vat_rate, ...).
 */
class SiteConfig
{
    protected ?object $row = null;

    public function row(): object
    {
        if ($this->row === null) {
            $this->row = DB::table('tbl_config')->where('id', 1)->first() ?? (object) [];
        }

        return $this->row;
    }

    public function refresh(): object
    {
        $this->row = null;

        return $this->row();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->vars()[$key] ?? $default;
    }

    /**
     * Every global the legacy config/main.php exposed, keyed by its old name.
     */
    public function vars(): array
    {
        $r = $this->row();

        return [
            'rowconfig' => $r,
            'company_name' => $r->company_name ?? '',
            'website' => $r->website ?? '',
            'trn' => $r->trn ?? '',
            // Settings > General tax profile (FTA plan F2, App\Support\TaxProfile): FAF company table + VAT return header.
            'company_name_ar' => (string) ($r->company_name_ar ?? ''),
            'company_address' => (string) ($r->company_address ?? ''),
            'emirate' => (string) ($r->emirate ?? ''),
            'tax_agency_name' => (string) ($r->tax_agency_name ?? ''),
            'tan' => (string) ($r->tan ?? ''),
            'tax_agent_name' => (string) ($r->tax_agent_name ?? ''),
            'taan' => (string) ($r->taan ?? ''),
            'cookie_lifetime' => (int) ($r->cookie_lifetime ?? 24),
            'backup_email' => $r->backup_email ?? '',
            'backup_frequency' => (int) ($r->backup_frequency ?? 24),
            'exchange_rate_accuracy' => (int) ($r->exchange_rate_accuracy ?? 4),
            'weight_accuracy' => (int) ($r->weight_accuracy ?? 3),
            'amount_accuracy' => (int) ($r->amount_accuracy ?? 2),
            'vat_rate' => (float) ($r->vat_rate ?? 0),
            // the VAT return periods chosen on the VAT Report page (App\Support\VatPeriods): 1-3 = the month
            // the first quarter starts in, 0 = monthly
            'vat_period' => (int) ($r->vat_period ?? 2),
            // Settings > General "VAT rules" (FTA plan F4, App\Support\TaxCodeResolver)
            'vat_tax_free_sales_code' => (string) ($r->vat_tax_free_sales_code ?? 'ZR'),
            'vat_rc_purchases' => (bool) ($r->vat_rc_purchases ?? true),
            // Settings > General "Corporate Tax" (App\Services\CorporateTaxService)
            'ct_trn' => (string) ($r->ct_trn ?? ''),
            'ct_year_start_month' => min(12, max(1, (int) ($r->ct_year_start_month ?? 1))),
            // The legacy config multiplied the stored value by 0.27218291. The column is read-only
            // in both settings screens, so a 0 (fresh install) falls back to the legacy 31.1035 —
            // every metal-rate conversion divides by this value.
            'grams_per_ounce_rate' => ((float) ($r->grams_per_ounce_rate ?? 0) > 0 ? (float) $r->grams_per_ounce_rate : 31.1035) * 0.27218291,
            // The plain grams in a troy ounce (no USD -> AED inside), for "Rate (Ounce)" <-> "Rate (g)"
            // with the form's own exchange rate: metalgrate = metalozrate / grams_per_ounce * metalexchangerate.
            'grams_per_ounce' => (float) ($r->grams_per_ounce_rate ?? 0) > 0 ? (float) $r->grams_per_ounce_rate : 31.1035,
            'usd_aed_rate' => (float) ($r->usd_aed_rate ?? 3.674),
            'logopicid' => $r->logopicid ?? 0,
            'widelogopicid' => $r->widelogopicid ?? 0,
            'widelogoarpicid' => $r->widelogoarpicid ?? 0,
            'faviconid' => $r->faviconid ?? 0,
            // Settings > General "Stamp" (assets/logo/<id>.png); 0 = the legacy bundled stamps (stampurl()).
            'stamppicid' => $r->stamppicid ?? 0,
            'metal_rate' => (float) ($r->metal_rate ?? 0),
            'actual_metal_rate' => (float) ($r->actual_metal_rate ?? 0),
            // Settings > General: language and country of the printed documents (App\Support\PrintLocale).
            'print_language' => (string) ($r->print_language ?? 'en'),
            'country' => (string) ($r->country ?? 'AE'),
            // Settings > General "Closing Date": 'MM-DD', no year (App\Support\ClosingDate); the password hash is never shared.
            'closing_date' => $r->closing_date ?? null,
            // Settings > General > Tax "E-invoicing start date" (App\Support\PostedDocument); null = off.
            'einvoice_start_date' => $r->einvoice_start_date ?? null,
            // Settings > Invoice Templates: the JSON template definitions of the designer
            // (App\Support\InvoiceTemplate). null = the built-in sheets print. Raw JSON on purpose —
            // vars() is a dumb column map; InvoiceTemplate decodes, validates and caches.
            'invoice_retail_template' => $r->invoice_retail_template ?? null,
            'invoice_wholesale_template' => $r->invoice_wholesale_template ?? null,
            // Settings > Printing: the default message of the Sales / Purchase Fixing Hedge Voucher
            // (App\Support\HedgeVoucherMessage); a fixing / hedged document may override it.
            'hedge_voucher_message' => (string) ($r->hedge_voucher_message ?? ''),
            'branch_limit' => (int) config('legacy.branch_limit', 4),
            'access_token' => (string) config('legacy.shopify.access_token'),
            'store_id' => (string) config('legacy.shopify.store_id'),
            'api_version' => (string) config('legacy.shopify.api_version'),
            'api_url' => 'https://'.config('legacy.shopify.store_id').'.myshopify.com/admin/api/'.config('legacy.shopify.api_version').'/',
            'openai_api_key' => (string) config('legacy.openai_api_key'),
        ];
    }
}
