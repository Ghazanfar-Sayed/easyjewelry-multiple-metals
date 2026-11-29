<?php

namespace App\Http\Controllers\Pages;

use App\Services\Ai\AiSettings;
use App\Services\EInvoice\Connection;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceSettings;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PasswordPolicy;
use App\Support\PostedDocument;
use App\Support\HedgeVoucherMessage;
use App\Support\PrintLocale;
use App\Support\TaxCodeResolver;
use App\Support\TaxProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of generalset.php — "General" settings (POST save: tbl_config + logo/wide logo/arabic logo/favicon uploads, POST remove_*: drop one of them; print language, country, the stamp upload, the closing date + password and the tax profile (App\Support\TaxProfile) are new). Port-era: the page is laid out in the tabs of TABS (the same as the Filament page) and its one Save also saves the AI Assistant tab. */
class GeneralsetController extends PageController
{
    /** Legacy remove_* submit button => tbl_config column reset to 0 after its file is deleted (remove_stamp is new). */
    public const REMOVE_LOGO_BUTTONS = [
        'remove_logo' => 'logopicid',
        'remove_widelogo' => 'widelogopicid',
        'remove_arwidelogo' => 'widelogoarpicid',
        'remove_stamp' => 'stamppicid',
    ];

    /**
     * The tabs of Settings > General, the same in both UIs (QuickBooks "Account and settings" style):
     * tab key (the Classic #hash and the Filament ?tab=) => label.
     */
    public const TABS = [
        'company' => 'Company',
        'tax' => 'Tax',
        'branding' => 'Branding & Printing',
        'accounting' => 'Accounting',
        'security' => 'Security',
        'ai' => 'AI Assistant',
    ];

    /** Field => tab, for the fields not covered by a rule in tabOf() (password policy, ai_*). */
    public const TAB_FIELDS = [
        'company_name' => 'company', 'company_name_ar' => 'company', 'website' => 'company', 'company_address' => 'company',
        'trn' => 'tax', 'emirate' => 'tax', 'vat_rate' => 'tax', 'vat_tax_free_sales_code' => 'tax', 'vat_rc_purchases' => 'tax',
        'ct_trn' => 'tax', 'ct_year_start_month' => 'tax', 'einvoice_start_date' => 'tax', 'einvoice_iban' => 'tax', 'einvoice_payment_means' => 'tax', 'einvoice_payment_terms' => 'tax',
        'einvoice_unit_gram' => 'tax', 'einvoice_unit_piece' => 'tax', 'einvoice_unit_carat' => 'tax', 'einvoice_send_b2c' => 'tax', 'einvoice_taxpayer_id' => 'tax', 'einvoice_grant_id' => 'tax', 'tax_agency_name' => 'tax', 'tan' => 'tax', 'tax_agent_name' => 'tax', 'taan' => 'tax',
        'logo' => 'branding', 'widelogo' => 'branding', 'arwidelogo' => 'branding', 'favicon' => 'branding', 'stamp' => 'branding',
        'print_language' => 'branding', 'country' => 'branding', 'hedge_voucher_message' => 'branding',
        'closing_date' => 'accounting', 'closing_password_new' => 'accounting', 'closing_password_confirm' => 'accounting', 'closing_password_current' => 'accounting',
        'exchange_rate_accuracy' => 'accounting', 'weight_accuracy' => 'accounting', 'amount_accuracy' => 'accounting',
        'grams_per_ounce_rate' => 'accounting', 'usd_aed_rate' => 'accounting',
        'cookie_lifetime' => 'security',
    ];

    /** The tab a field (or a dotted sub-field such as ai_commands.0.name) is on; Company when unknown. */
    public static function tabOf(?string $field): string
    {
        $field = explode('.', (string) $field)[0];

        return match (true) {
            isset(self::TAB_FIELDS[$field]) => self::TAB_FIELDS[$field],
            array_key_exists($field, PasswordPolicy::SETTINGS) => 'security',
            str_starts_with($field, 'ai_') => 'ai',
            default => 'company',
        };
    }

    /** Legacy: !empty($picid) && file_exists("assets/logo/".$picid.".png") — enables the Remove button. */
    public static function logoUploaded(mixed $picid): bool
    {
        return ! empty($picid) && is_file(public_path('assets/logo/'.$picid.'.png'));
    }

    public function index(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        return view('pages.generalset');
    }

    /**
     * POST /generalset/einvoicetest — e-invoicing W3: "Test connection" of Tax › E-invoicing (the configured provider,
     * App\Support\EInvoiceReceivedUi::testConnection()). Nothing is saved.
     */
    public function einvoiceTest(Request $request)
    {
        abort_unless(LegacyAccess::allows('generalset'), 403);
        $test = EInvoiceReceivedUi::testConnection();

        return swal_redirect($test['title'], $test['text'], $test['icon'], '/generalset#tax');
    }

    public function store(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        // Remove uploaded branding files (each Remove button submits the form on its own)
        foreach ([...array_keys(self::REMOVE_LOGO_BUTTONS), 'remove_favicon'] as $button) {
            if ($request->has($button)) {
                $this->removeBranding($button);

                return redirect('/generalset#branding');
            }
        }

        if ($request->has('save')) {
            // Closing date (new): refused as a whole before anything is saved
            $closing = ClosingDate::instance();
            $closingError = $closing->settingsError(
                $request->input('closing_date'),
                $request->input('closing_password_new'),
                $request->input('closing_password_confirm'),
                $request->input('closing_password_current'),
            );
            if ($closingError !== null) {
                return $this->refuse($request, $closingError['field'], $closingError['message']);
            }

            // Tax profile (FTA plan F2): the same rules as the Filament page
            [$tax, $taxError] = TaxProfile::fromInput($request->only(['company_name', 'trn', 'emirate', ...array_keys(TaxProfile::FIELDS)]));
            if ($taxError !== null) {
                return $this->refuse($request, $taxError['field'], $taxError['message']);
            }

            // E-invoicing register: the start date (empty = off); a form without it keeps the stored one
            [$einvoiceStart, $einvoiceError] = $request->has('einvoice_start_date')
                ? PostedDocument::startDateFromInput($request->input('einvoice_start_date'))
                : [PostedDocument::startDate(), null];
            if ($einvoiceError !== null) {
                return $this->refuse($request, 'einvoice_start_date', $einvoiceError);
            }

            // E-invoicing W0 (App\Support\EInvoiceSettings): IBAN, payment means and terms, unit codes, B2C;
            // a form without them keeps the stored ones
            [$einvoiceSettings, $einvoiceSettingsError] = EInvoiceSettings::fromInput($request->only(array_keys(EInvoiceSettings::DEFAULTS)));
            if ($einvoiceSettingsError !== null) {
                return $this->refuse($request, $einvoiceSettingsError['field'], $einvoiceSettingsError['message']);
            }
            $tax += $einvoiceSettings;

            // E-invoicing W3: the shop's taxpayer / grant id at the provider (App\Services\EInvoice\Connection);
            // a form without them keeps the stored ones. The API key is never here (.env).
            [$einvoiceConnection, $einvoiceConnectionError] = Connection::fromInput($request->only(array_keys(Connection::SETTINGS)));
            if ($einvoiceConnectionError !== null) {
                return $this->refuse($request, $einvoiceConnectionError['field'], $einvoiceConnectionError['message']);
            }

            // AI Assistant tab (port-era): the same save as POST /generalset/ai (AisettingsController),
            // only when the form carries the AI tab, so a form without it keeps the stored AI settings.
            if ($request->has('ai_settings_form')) {
                $aiError = AisettingsController::saveRequest($request);
                if ($aiError !== null) {
                    return $this->refuse($request, 'ai_policy_file', $aiError);
                }
            }

            $logopicid = cfg('logopicid');
            $widelogopicid = cfg('widelogopicid');
            $widelogoarpicid = cfg('widelogoarpicid');
            $stamppicid = cfg('stamppicid');

            // vat_rate and usd_aed_rate are read-only on both pages and are not taken from the request
            // (FTA: changes to the processing logic are restricted).
            // FTA plan F18: the password policy (a form without its fields keeps the stored ones)
            $tax += PasswordPolicy::fromInput($request->only(array_keys(PasswordPolicy::SETTINGS)));

            DB::table('tbl_config')->where('id', 1)->update($tax + [
                'website' => mb_substr((string) $request->input('website', ''), 0, 50),
                'cookie_lifetime' => (int) $request->input('cookie_lifetime', 24),
                'exchange_rate_accuracy' => (int) $request->input('exchange_rate_accuracy', 0),
                'weight_accuracy' => (int) $request->input('weight_accuracy', 0),
                'amount_accuracy' => (int) $request->input('amount_accuracy', 0),
                // VAT rules (FTA plan F4, App\Support\TaxCodeResolver); a form without them keeps the stored ones
                'vat_tax_free_sales_code' => in_array((string) $request->input('vat_tax_free_sales_code'), TaxCodeResolver::TAX_FREE_SALES_CODES, true)
                    ? (string) $request->input('vat_tax_free_sales_code') : TaxCodeResolver::taxFreeSalesCode(),
                'vat_rc_purchases' => $request->has('vat_rc_purchases') ? ($request->boolean('vat_rc_purchases') ? 1 : 0) : (TaxCodeResolver::rcPurchases() ? 1 : 0),
                // UAE Corporate Tax (App\Services\CorporateTaxService); a form without them keeps the stored ones
                'ct_trn' => $request->has('ct_trn') ? (mb_substr(trim((string) $request->input('ct_trn')), 0, 30) ?: null) : cfg('ct_trn'),
                'ct_year_start_month' => min(12, max(1, (int) ($request->input('ct_year_start_month') ?: (cfg('ct_year_start_month') ?: 1)))),
                'einvoice_start_date' => $einvoiceStart,
                'print_language' => array_key_exists((string) $request->input('print_language'), PrintLocale::LANGUAGES) ? (string) $request->input('print_language') : PrintLocale::language(),
                'country' => array_key_exists((string) $request->input('country'), PrintLocale::COUNTRIES) ? (string) $request->input('country') : PrintLocale::country(),
                // the hedge voucher's default message; a form without the field keeps the stored one
                'hedge_voucher_message' => $request->exists('hedge_voucher_message')
                    ? HedgeVoucherMessage::settingValue($request->input('hedge_voucher_message'))
                    : (cfg('hedge_voucher_message') ?: null),
            ]);

            Connection::save($einvoiceConnection);

            $closing->saveSettings($request->input('closing_date'), $request->input('closing_password_new'));

            // Logo → public/assets/logo/<random>.png
            if ($request->hasFile('logo') && $request->file('logo')->isValid()) {
                $this->deleteLogo($logopicid);

                $random_number = generaterandomnumber(9);

                if ($request->file('logo')->move(public_path('assets/logo'), $random_number.'.png')) {
                    DB::table('tbl_config')->where('id', 1)->update(['logopicid' => $random_number]);
                }
            }

            // Wide logo → public/assets/logo/<random>.png
            if ($request->hasFile('widelogo') && $request->file('widelogo')->isValid()) {
                $this->deleteLogo($widelogopicid);

                $random_number = generaterandomnumber(9);

                if ($request->file('widelogo')->move(public_path('assets/logo'), $random_number.'.png')) {
                    DB::table('tbl_config')->where('id', 1)->update(['widelogopicid' => $random_number]);
                }
            }

            // Wide logo (Arabic) → public/assets/logo/<random>.png
            if ($request->hasFile('arwidelogo') && $request->file('arwidelogo')->isValid()) {
                $this->deleteLogo($widelogoarpicid);

                $random_number = generaterandomnumber(9);

                if ($request->file('arwidelogo')->move(public_path('assets/logo'), $random_number.'.png')) {
                    DB::table('tbl_config')->where('id', 1)->update(['widelogoarpicid' => $random_number]);
                }
            }

            // Stamp (new) → public/assets/logo/<random>.png, printed by the STAMP buttons (stampurl())
            if ($request->hasFile('stamp') && $request->file('stamp')->isValid()) {
                $this->deleteLogo($stamppicid);

                $random_number = generaterandomnumber(9);

                if ($request->file('stamp')->move(public_path('assets/logo'), $random_number.'.png')) {
                    DB::table('tbl_config')->where('id', 1)->update(['stamppicid' => $random_number]);
                }
            }

            // Favicon → public/favicon.ico
            if ($request->hasFile('favicon') && $request->file('favicon')->isValid()) {
                $target_path = public_path('favicon.ico');
                if (is_file($target_path)) {
                    @unlink($target_path);
                }

                $request->file('favicon')->move(public_path(), 'favicon.ico');
            }

            app(SiteConfig::class)->refresh();

            // "Save and remove" (a Remove button pressed with unsaved changes): the removal follows the save
            $thenRemove = (string) $request->input('then_remove');
            if (array_key_exists($thenRemove, self::REMOVE_LOGO_BUTTONS) || $thenRemove === 'remove_favicon') {
                $this->removeBranding($thenRemove);
            } elseif ($thenRemove === 'remove_ai_policy') {
                AiSettings::removePolicy();
            }

            // legacy: header('Location: '.$_SERVER['PHP_SELF']); back on the tab that was open
            $tab = (string) $request->input('active_tab');

            return redirect('/generalset'.(array_key_exists($tab, self::TABS) ? '#'.$tab : ''));
        }

        return back();
    }

    /** A refused save: back on the tab of the field, which is marked, with what was typed (passwords and files excepted). */
    private function refuse(Request $request, ?string $field, string $message)
    {
        return swal_redirect('Please try again !', $message, 'error', '/generalset#'.self::tabOf($field))
            ->with('generalset_error', $field)
            ->withInput($request->except(['_token', 'closing_password_new', 'closing_password_confirm', 'closing_password_current']));
    }

    /** Legacy remove_logo / remove_widelogo / remove_arwidelogo / remove_favicon (+ remove_stamp): delete the file, reset its id to 0. */
    private function removeBranding(string $button): void
    {
        if ($button === 'remove_favicon') {
            $target_path = public_path('favicon.ico');
            if (is_file($target_path)) {
                @unlink($target_path);
            }

            return;
        }

        $column = self::REMOVE_LOGO_BUTTONS[$button];
        $this->deleteLogo(cfg($column));

        DB::table('tbl_config')->where('id', 1)->update([$column => 0]);

        app(SiteConfig::class)->refresh();
    }

    /** legacy: if(!empty($picid) && file_exists(...)) unlink("assets/logo/".$picid.".png") */
    private function deleteLogo(mixed $picid): void
    {
        if (empty($picid)) {
            return;
        }

        $target_path = public_path('assets/logo/'.$picid.'.png');
        if (is_file($target_path)) {
            @unlink($target_path);
        }
    }
}
