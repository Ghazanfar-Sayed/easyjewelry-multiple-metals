<?php

namespace App\Http\Controllers\Print;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Support\HedgeFixingVoucher;
use App\Support\Legacy;
use App\Support\PanelLink;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * /admin/print/hedge-voucher/{source}/{id} — the Sales / Purchase Fixing Hedge Voucher of a metal
 * fixing (source = fixing) or of every fixing a hedged invoice / bill / opening raised. Port-era print
 * (no legacy file); the Classic /fixinghedgevoucher renders the same sheet (App\Support\HedgeFixingVoucher).
 */
class FixingHedgeVoucherController extends PrintController
{
    public function show(string $source, int $id)
    {
        $data = HedgeFixingVoucher::build($source, $id);
        abort_if($data === null, 404);

        validatepermission(Legacy::sessionBranch(), $data['first']->branch);

        if (! HedgeFixingVoucher::allowed($source, $data['owner'])) {
            throw new HttpResponseException(redirect(PanelLink::home()));
        }

        return view('print.fixing-hedge-voucher', $data + [
            'backUrl' => match ($source) {
                'invoice' => InvoiceResource::getUrl('view', ['record' => $id]),
                'bill' => BillResource::getUrl('view', ['record' => $id]),
                'opening' => OpeningResource::getUrl('view', ['record' => $id]),
                default => FixMetalResource::getUrl('view', ['record' => $id]),
            },
        ]);
    }
}
