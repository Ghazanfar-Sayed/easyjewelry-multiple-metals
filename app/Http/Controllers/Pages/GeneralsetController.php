<?php

namespace App\Http\Controllers\Pages;

use App\Services\SiteConfig;
use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of generalset.php — "General" settings (POST save: tbl_config + logo/wide logo/arabic logo/favicon uploads; print language and country are new). */
class GeneralsetController extends PageController
{
    public function index(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        return view('pages.generalset');
    }

    public function store(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        if ($request->has('save')) {
            $logopicid = cfg('logopicid');
            $widelogopicid = cfg('widelogopicid');
            $widelogoarpicid = cfg('widelogoarpicid');

            DB::table('tbl_config')->where('id', 1)->update([
                'company_name' => (string) $request->input('company_name', ''),
                'website' => (string) $request->input('website', ''),
                'trn' => (string) $request->input('trn', ''),
                'cookie_lifetime' => (int) $request->input('cookie_lifetime', 24),
                'exchange_rate_accuracy' => (int) $request->input('exchange_rate_accuracy', 0),
                'weight_accuracy' => (int) $request->input('weight_accuracy', 0),
                'amount_accuracy' => (int) $request->input('amount_accuracy', 0),
                'vat_rate' => (float) $request->input('vat_rate', 0),
                'usd_aed_rate' => (float) $request->input('usd_aed_rate', 0),
                'print_language' => array_key_exists((string) $request->input('print_language'), PrintLocale::LANGUAGES) ? (string) $request->input('print_language') : PrintLocale::language(),
                'country' => array_key_exists((string) $request->input('country'), PrintLocale::COUNTRIES) ? (string) $request->input('country') : PrintLocale::country(),
            ]);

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

    /** legacy: unlink("assets/logo/".$picid.".png") */
    private function deleteLogo(mixed $picid): void
    {
        if ($picid === null || $picid === '') {
            return;
        }

        $target_path = public_path('assets/logo/'.$picid.'.png');
        if (is_file($target_path)) {
            @unlink($target_path);
        }
    }
}
