{{-- PORT-ERA ADDITION: "Print hedge voucher" — the Sales / Purchase Fixing Hedge Voucher
     (App\Support\HedgeFixingVoucher) of a fixing ($source = fixing) or of the fixings a hedged invoice /
     bill / opening raised. Only when there is a fixing and the role may print that kind. --}}
@if (\App\Support\HedgeFixingVoucher::exists($source, $id) && \App\Support\HedgeFixingVoucher::canPrint($source))
<a class="btn btn-outline-success" href="{{ \App\Support\HedgeFixingVoucher::classicUrl($source, $id) }}" target="_blank"><i class="fas fa-print"></i> Print hedge voucher</a>
@endif
