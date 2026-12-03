{{-- PORT-ERA ADDITION: the P2P row of Enter / Edit Transaction (currency) — App\Support\CurrencyTransactionKind.
     A P2P posts From Party (#party, the page's Party) -> To Party (#toparty); the amount is in the From
     party's currency (#currency, set from the party as for a normal one), the To amount in the To party's
     currency; the rate is shown only when the two currencies differ (to_amount = amount x rate, either can
     be typed). Shown / enabled by pages.partials.currency-transaction-kind-js. --}}
<div class="row p2p-only" style="display:none">
    <div class="col-md-4">
        <label>To Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <div class="input-group">
            <select class="form-control toparty" name="toparty" id="toparty" autocomplete="off" disabled><option value="" disabled selected>Select To Party</option>{!! fetchselectparty($branch) !!}</select>
            <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
            </div>
        </div>
    </div>

    <div class="col-md-2">
        <label>To Currency</label>
        <div class="input-group">
            <input class="form-control" id="to_currencyabb" value="{{ $toCurrencyAbb ?? '' }}" aria-label="To Currency" disabled>
            <input type="hidden" id="to_currency" value="{{ $toCurrency ?? '' }}">
        </div>
    </div>

    <div class="col-md-3 p2p-rate">
        <label>Rate</label>
        <div class="input-group">
            <input type="text" class="form-control autonumericexchangerate" id="p2prate" name="p2prate" aria-label="Rate" autocomplete="off" value="1" disabled>
            <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
            </div>
        </div>
        <small class="text-muted p2p_rate_hint"></small>
    </div>

    <div class="col-md-3">
        <label>To Amount</label>
        <div class="input-group">
            <input type="text" class="form-control autonumericamount" id="to_amount" name="to_amount" aria-label="To Amount" autocomplete="off" disabled>
            <div class="input-group-append">
                <span class="input-group-text to_currency_abbchange"><b>{{ $toCurrencyAbb ?? '' }}</b></span>
            </div>
        </div>
    </div>
</div>
<br class="p2p-only" style="display:none">
