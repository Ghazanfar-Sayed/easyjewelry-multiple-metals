<?php

namespace App\Http\Controllers\Pages;

use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\PasswordPolicy;
use App\Support\PrintLocale;
use App\Support\TaxCodeResolver;
use App\Support\TaxProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of generalset.php — "General" settings (POST save: tbl_config + logo/wide logo/arabic logo/favicon uploads, POST remove_*: drop one of them; print language, country, the stamp upload, the closing date + password and the tax profile (App\Support\TaxProfile) are new). */
class GeneralsetController extends PageController
{
    /** Legacy remove_* submit button => tbl_config column reset to 0 after its file is deleted (remove_stamp is new). */
    public const REMOVE_LOGO_BUTTONS = [
        'remove_logo' => 'logopicid',
        'remove_widelogo' => 'widelogopicid',
        'remove_arwidelogo' => 'widelogoarpicid',
        'remove_stamp' => 'stamppicid',
    ];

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

    public function store(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        // Remove uploaded branding files (each Remove button submits the form on its own)
        foreach (self::REMOVE_LOGO_BUTTONS as $button => $column) {
            if ($request->has($button)) {
                $this->deleteLogo(cfg($column));

                DB::table('tbl_config')->where('id', 1)->update([$column => 0]);

                app(SiteConfig::class)->refresh();

                return redirect('/generalset');
            }
        }

        if ($request->has('remove_favicon')) {
            $target_path = public_path('favicon.ico');
            if (is_file($target_path)) {
                @unlink($target_path);
            }

            return redirect('/generalset');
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
                return swal_redirect('Please try again !', $closingError['message']);
            }

            // Tax profile (FTA plan F2): the same rules as the Filament page
            [$tax, $taxError] = TaxProfile::fromInput($request->only(['company_name', 'trn', 'emirate', ...array_keys(TaxProfile::FIELDS)]));
            if ($taxError !== null) {
                return swal_redirect('Please try again !', $taxError['message']);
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
                'print_language' => array_key_exists((string) $request->input('print_language'), PrintLocale::LANGUAGES) ? (string) $request->input('print_language') : PrintLocale::language(),
                'country' => array_key_exists((string) $request->input('country'), PrintLocale::COUNTRIES) ? (string) $request->input('country') : PrintLocale::country(),
            ]);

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

            // legacy: header('Location: '.$_SERVER['PHP_SELF'])
            return redirect('/generalset');
        }

        return back();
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
