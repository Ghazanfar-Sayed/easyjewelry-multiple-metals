{{--
  The Purchase Fixing form shared by pages/purchasefixing, pages/editpurchasefixing and
  pages/viewpurchasefixing (new, no legacy file; WinGold Next layout, the app's AdminLTE style).
  $pfMode = 'create' | 'edit' | 'view'. Every computed figure is re-asked from
  /ajax/ajaxpurchasefixingcalc (App\Support\PurchaseFixingMath) and only displayed here.

  Deviation: "Buyer" is the same party select as Supplier (there is no buyer concept in the
  codebase — tbl_party has no buyer flag; enterbill's billpurchaser is a user). It is not stored:
  tbl_purchase_fixing has no buyer column (step-1 schema).
--}}
@php
  $pfReadonly = $pfMode === 'view';
  $pfDisabled = $pfReadonly ? 'disabled' : '';
  $pfRow = $row ?? null;
  $pfVal = fn (string $key, $default = null) => $pfRow !== null ? ($pfRow->{$key} ?? $default) : $default;
  $pfNum = fn ($v, int $dp = 2) => $v === null || $v === '' ? '' : number_format((float) $v, $dp, '.', '');
  $pfDateVal = fn ($v) => $v ? date('d/m/Y', strtotime((string) $v)) : '';
  $pfPrimaryCurrency = (int) (DB::table('tbl_currency')->where('primary_currency', 1)->value('id') ?? 1);
@endphp

<div class="card-body">

  {{-- header row 1: supplier (left) / document currency (right) --}}
  <div class="row">
    <div class="col-md-6">
      <label>Supplier</label> <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-party-button')
      <div class="input-group">
        <select class="form-control party" name="party" id="pfparty" autocomplete="off" required {{ $pfDisabled }}>
          <option value="" disabled @selected($pfVal('party') === null)>Select Supplier</option>
          @foreach ($parties as $value => $label)
            <option value="{{ $value }}" @selected((int) $pfVal('party', 0) === (int) $value)>{{ $label }}</option>
          @endforeach
        </select>
        <div class="input-group-append">
          <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
        </div>
      </div>
      @include('partials.add-party-hint')

      <label class="mt-2">Currency</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input class="form-control" id="pfcurrencyabb" value="{{ fetchcurrencyabb($pfVal('currency')) }}" disabled>
        <div class="input-group-append">
          <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
        </div>
      </div>
    </div>

    <div class="col-md-6">
      <label>Document Currency</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <select class="form-control" name="currency" id="pfcurrency" required {{ $pfDisabled }}>
          @foreach ($currencies as $value => $label)
            <option value="{{ $value }}" @selected((int) $pfVal('currency', $pfPrimaryCurrency) === (int) $value)>{{ $label }}</option>
          @endforeach
        </select>
        <div class="input-group-append">
          <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
        </div>
      </div>

      <label class="mt-2">Exchange Rate</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control autonumericexchangerate" name="exchangeratepurchasefixing" id="pfexchangerate" autocomplete="off" value="{{ $pfNum($pfVal('exchangerate', 1), (int) $exchange_rate_accuracy) }}" required {{ $pfReadonly ? 'readonly' : '' }}>
        <div class="input-group-append">
          <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
        </div>
      </div>
    </div>
  </div>

  <br>

  {{-- header row 2: document meta --}}
  <div class="row">
    <div class="col-md-3">
      <label>Document No</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control" id="pfdocnumber" value="{{ $docnumber }}" autocomplete="off" readonly>
        <div class="input-group-append">
          <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <label>Reference No</label>
      <input type="text" class="form-control" name="referencenumber" id="pfreferencenumber" autocomplete="off" value="{{ $pfVal('reference_number') }}" {{ $pfReadonly ? 'readonly' : '' }}>
    </div>
    <div class="col-md-3">
      <label>Document Date</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control" name="date" id="pfdate" autocomplete="off" placeholder="dd/mm/yyyy" value="{{ $pfDateVal($pfVal('date')) }}" required {{ $pfReadonly ? 'readonly' : '' }}>
        <div class="input-group-append">
          <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <label>Reference Date</label>
      <input type="text" class="form-control" name="referencedate" id="pfreferencedate" autocomplete="off" placeholder="dd/mm/yyyy" value="{{ $pfDateVal($pfVal('reference_date')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
    </div>
  </div>

  <br>

  <div class="row">
    <div class="col-md-3">
      <label>Terms of Payment</label>
      <input type="text" class="form-control" name="termsofpayment" id="pftermsofpayment" autocomplete="off" value="{{ $pfVal('terms_of_payment') }}" {{ $pfReadonly ? 'readonly' : '' }}>
    </div>
    <div class="col-md-3">
      <label>Due Date</label>
      <input type="text" class="form-control" name="duedate" id="pfduedate" autocomplete="off" placeholder="dd/mm/yyyy" value="{{ $pfDateVal($pfVal('due_date')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
    </div>
    <div class="col-md-3">
      <label>Fixing Type</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <select class="form-control" name="fixingtype" id="pffixingtype" {{ $pfDisabled }}>
        <option value="1" @selected((int) $pfVal('fixing_type', 1) === 1)>Normal</option>
        <option value="2" @selected((int) $pfVal('fixing_type', 1) === 2)>Hedge</option>
      </select>
    </div>
  </div>

  <br>

  {{-- the tabs (WinGold: Item / Additional Charges Detail / Payment Detail) --}}
  <div class="card card-primary card-outline card-outline-tabs">
    <div class="card-header p-0 border-bottom-0">
      <ul class="nav nav-tabs">
        <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#pftabitem" role="tab">Item</a></li>
        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#pftabcharges" role="tab">Additional Charges Detail</a></li>
        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#pftabpayment" role="tab">Payment Detail</a></li>
      </ul>
    </div>
    <div class="card-body">
      <div class="tab-content">

        {{-- Item --}}
        <div class="tab-pane fade show active" id="pftabitem" role="tabpanel">
          <div class="row">
            <div class="col-md-3">
              <label>Item Type</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <select class="form-control" name="pfmetal" id="pfmetal" required {{ $pfDisabled }}>
                @foreach ($metaloptions as $value => $label)
                  <option value="{{ $value }}" @selected((int) \App\Support\Metal::normalise($pfVal('metal_type_id')) === (int) $value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-4">
              <label>&nbsp;</label>
              <div class="input-group">
                <button type="button" class="btn btn-info btn-flat" data-toggle="modal" data-target="#pfratedefinitionmodal" {{ $pfDisabled }}>Metal Rate Definition</button>
                <span class="form-control-plaintext ml-2" id="pfratesummary" style="line-height:38px"></span>
              </div>
            </div>
            <div class="col-md-5">
              <label>&nbsp;</label>
              <div class="input-group">
                <button type="button" class="btn btn-info btn-flat" data-toggle="modal" data-target="#pfpremiumdefinitionmodal" {{ $pfDisabled }}>Premium Rate Definition</button>
                <span class="form-control-plaintext ml-2" id="pfpremiumsummary" style="line-height:38px"></span>
              </div>
            </div>
          </div>

          <br>

          {{-- Gross Weight / Rate / Amount box --}}
          <div class="row">
            <div class="col-md-3">
              <label>Gross Weight (GMS)</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
                <input type="text" class="form-control autonumericweight pfcalc" name="grossweight" id="pfgrossweight" autocomplete="off" value="{{ $pfNum($pfVal('gross_weight'), (int) $weight_accuracy) }}" required {{ $pfReadonly ? 'readonly' : '' }}>
                <div class="input-group-append"><span class="input-group-text"><b>g</b></span></div>
              </div>
            </div>
            <div class="col-md-3">
              <label>Metal Rate (AED)</label>
              <input type="text" class="form-control autonumericrate8" id="pfaedmetalrate" value="{{ $pfNum($pfVal('metal_rate_aed'), 8) }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Premium Rate (AED)</label>
              <input type="text" class="form-control autonumericrate8" id="pfaedpremiumrate" value="{{ $pfNum($pfVal('premium_rate_aed'), 8) }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Metal Value (AED)</label>
              <input type="text" class="form-control autonumericamount" id="pfmetalvalue" value="{{ $pfNum($pfVal('metal_value')) }}" readonly>
            </div>
          </div>

          <br>

          <div class="row">
            <div class="col-md-3">
              <label>Premium Value (AED)</label>
              <input type="text" class="form-control autonumericamount" id="pfpremiumvalue" value="{{ $pfNum($pfVal('premium_value')) }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Total Amount (AED)</label>
              <input type="text" class="form-control autonumericamount" id="pftotalamount" value="{{ $pfNum($pfVal('gross_amount')) }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Net Amount (AED)</label>
              <input type="text" class="form-control autonumericamount" id="pftabnetamount" value="{{ $pfNum($pfVal('net_amount')) }}" readonly>
            </div>
          </div>

          <br>

          <div class="row">
            <div class="col-md-3">
              <label>Buyer</label>
              <select class="form-control" name="buyer" id="pfbuyer" {{ $pfDisabled }}>
                <option value="" selected>Select Buyer</option>
                @foreach ($parties as $value => $label)
                  <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <div class="form-check">
                <input type="checkbox" class="form-check-input" id="pfnotescheck" {{ $pfDisabled }}>
                <label class="form-check-label" for="pfnotescheck">Notes</label>
              </div>
              <textarea class="form-control" name="memo" id="pfmemo" rows="2" {{ $pfReadonly ? 'readonly' : '' }}>{{ $pfVal('memo') }}</textarea>
            </div>
          </div>

          {{-- the rate definitions, filled by the modals --}}
          <input type="hidden" name="rateuom" id="pfrateuom" value="{{ $pfVal('rate_uom', 'OZ') }}">
          <input type="hidden" name="ratecurrency" id="pfratecurrency" value="{{ $pfVal('rate_currency', $pfPrimaryCurrency) }}">
          <input type="hidden" name="metalrate" id="pfmetalrate" value="{{ $pfNum($pfVal('metal_rate'), 8) ?: '0' }}">
          <input type="hidden" name="metalrateexch" id="pfmetalrateexch" value="{{ $pfNum($pfVal('metal_rate_exch', (float) $usd_aed_rate), 8) }}">
          <input type="hidden" name="premiumuom" id="pfpremiumuom" value="{{ $pfVal('premium_uom', 'OZ') }}">
          <input type="hidden" name="premiumcurrency" id="pfpremiumcurrency" value="{{ $pfVal('premium_currency', $pfPrimaryCurrency) }}">
          <input type="hidden" name="premiumrate" id="pfpremiumrate" value="{{ $pfNum($pfVal('premium_rate'), 8) ?: '0' }}">
          <input type="hidden" name="premiumexch" id="pfpremiumexch" value="{{ $pfNum($pfVal('premium_exch', (float) $usd_aed_rate), 8) }}">
        </div>

        {{-- Additional Charges Detail --}}
        <div class="tab-pane fade" id="pftabcharges" role="tabpanel">
          <div class="row">
            <div class="col-md-3">
              <label>Add. Charges (AED)</label>
              <input type="text" class="form-control autonumericamount pfcalc" name="additionalcharges" id="pfadditionalcharges" autocomplete="off" value="{{ $pfNum($pfVal('additional_charges')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
            </div>
          </div>
        </div>

        {{-- Payment Detail --}}
        <div class="tab-pane fade" id="pftabpayment" role="tabpanel">
          <div class="row">
            <div class="col-md-3">
              <label>Cash Payment (AED)</label>
              <input type="text" class="form-control autonumericamount pfcalc" name="cashpayment" id="pfcashpayment" autocomplete="off" value="{{ $pfNum($pfVal('cash_payment')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
            </div>
            <div class="col-md-3">
              <label>Other Payment (AED)</label>
              <input type="text" class="form-control autonumericamount pfcalc" name="otherpayment" id="pfotherpayment" autocomplete="off" value="{{ $pfNum($pfVal('other_payment')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
            </div>
            <div class="col-md-3">
              {{-- the bank the Other (Bank Wire) payment goes from, like enterbill's payment footer --
                   its tbl_transaction_currency row's bank_account, so the bank balance goes down --}}
              <label>Bank</label>
              <select class="form-control" name="otherbank" id="pfotherbank" {{ $pfDisabled }}>
                <option value="" @selected(! ($pfOtherBank ?? 0))>Select Bank</option>
                @foreach ($pfBankOptions as $value => $label)
                  <option value="{{ $value }}" @selected((int) ($pfOtherBank ?? 0) === (int) $value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>

  {{-- footer totals block (enterbill style; WinGold shows Net Amount twice, kept for exact match) --}}
  <div class="row">
    <div class="col-md-3">
      <label>Actual Pure Wt. (GMS)</label>
      <div class="input-group">
        <input type="text" class="form-control autonumericweight pfcalc" name="pureweight" id="pfpureweight" autocomplete="off" value="{{ $pfNum($pfVal('pure_weight'), (int) $weight_accuracy) }}" {{ $pfReadonly ? 'readonly' : '' }}>
        <div class="input-group-append"><span class="input-group-text"><b>g</b></span></div>
      </div>
    </div>
    <div class="col-md-3">
      <label>Gross Amount (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pfgrossamount" value="{{ $pfNum($pfVal('gross_amount')) }}" readonly>
    </div>
    <div class="col-md-3">
      <label>Rounding (AED)</label>
      <input type="text" class="form-control autonumericamount pfcalc" name="rounding" id="pfrounding" autocomplete="off" value="{{ $pfNum($pfVal('rounding')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
    </div>
    <div class="col-md-3">
      <label>Discount (AED)</label>
      <input type="text" class="form-control autonumericamount pfcalc" name="discount" id="pfdiscount" autocomplete="off" value="{{ $pfNum($pfVal('discount')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
    </div>
  </div>

  <br>

  <div class="row">
    <div class="col-md-3">
      <label>Add. Charges (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pffootaddcharges" value="{{ $pfNum($pfVal('additional_charges')) }}" readonly>
    </div>
    <div class="col-md-3">
      <label>Net Amount (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pfnetamount" value="{{ $pfNum($pfVal('net_amount')) }}" readonly>
    </div>
    <div class="col-md-3">
      <label>Net Amount (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pfnetamount2" value="{{ $pfNum($pfVal('net_amount')) }}" readonly>
    </div>
    <div class="col-md-3">
      <label>Cash Payment (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pffootcash" value="{{ $pfNum($pfVal('cash_payment')) }}" readonly>
    </div>
  </div>

  <br>

  <div class="row">
    <div class="col-md-3">
      <label>Other Payment (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pffootother" value="{{ $pfNum($pfVal('other_payment')) }}" readonly>
    </div>
    <div class="col-md-3">
      <label>Outstanding (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pfoutstanding" value="{{ $pfNum($pfVal('outstanding')) }}" readonly>
    </div>
    <div class="col-md-3">
      <label>Total Amount (AED)</label>
      <input type="text" class="form-control autonumericamount" id="pftotal" value="{{ $pfNum($pfVal('total')) }}" readonly>
    </div>
  </div>

</div>

@push('modals')
  @include('modals.modalpurchaseratedefinition')
  @include('modals.modalpurchasepremiumdefinition')
@endpush

@push('scripts')
<script>
$(document).ready (function (){

  var branch = {{ $branch != null ? (int) $branch : 0 }};

  if(branch == 0){
    $('#togopagemodalchoosebranch').val("{{ url('/purchasefixing') }}?branch=");
    $('#choosebranchmodal').modal({
      backdrop: 'static',
      keyboard: false
    });
  }

  $("#pfparty").selectize();

  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};

  const autonumericexchangerate = {
    modifyValueOnWheel: false,
    unformatOnSubmit : true,
    minimumValue: 0,
    decimalPlaces : exchange_rate_accuracy,
  };
  AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);

  const autonumericweight = {
    modifyValueOnWheel: false,
    unformatOnSubmit : true,
    minimumValue: 0,
    decimalPlaces : weight_accuracy,
  };
  AutoNumeric.multiple(".autonumericweight",null, autonumericweight);

  const autonumericamount = {
    modifyValueOnWheel: false,
    unformatOnSubmit : true,
    decimalPlaces : amount_accuracy,
  };
  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);

  // the per-gram rates keep 8 decimals (tbl_purchase_fixing decimal(20,8))
  const autonumericrate8 = {
    modifyValueOnWheel: false,
    unformatOnSubmit : true,
    decimalPlaces : 8,
  };
  AutoNumeric.multiple(".autonumericrate8",null, autonumericrate8);

  $('#pfdate,#pfreferencedate,#pfduedate').datepicker({
    todayBtn: "linked",
    autoclose: true,
    todayHighlight: true,
    format: 'dd/mm/yyyy',
  });
  if (!$('#pfdate').val()) {
    $('#pfdate').datepicker('setDate', new Date());
  }

  // supplier change: its balance (partials/partybalance), currency and exchange rate (enterbill's flow)
  $('#pfparty').on('change', function() {
    var pid = $(this).val();
    $.ajax({
      url:"{{ url('/ajax/ajaxgetpartybal') }}",
      method:"get",
      data:{id:pid},
      success:function(data){
        AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
        AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);
        $(".currency_abbpartybalance").html("<b>"+data[4]+"</b>");
        $('#pfcurrency').val(data[3]);
        $('#pfcurrencyabb').val(data[4]);
        AutoNumeric.getAutoNumericElement('#pfexchangerate').set(data[5]);
        pfRecalc();
      },dataType:"json"
    });
  });

  function pfNumber(selector){
    var el = AutoNumeric.getAutoNumericElement(selector);
    return el ? el.getNumber() : Number(String($(selector).val() || '0').replace(/,/g,''));
  }

  // every computed figure comes from the server (App\Support\PurchaseFixingMath): the page shows
  // exactly what a save would write
  function pfRecalc(){
    // Actual Pure Wt. defaults to the gross weight while its box is empty
    var gross = pfNumber('#pfgrossweight');
    var pure = $('#pfpureweight').val() !== '' ? pfNumber('#pfpureweight') : gross;

    $.ajax({
      url:"{{ url('/ajax/ajaxpurchasefixingcalc') }}",
      method:"post",
      data:{
        weight: pure,
        metal_rate: pfNumber('#pfmetalrate'),
        metal_rate_exch: pfNumber('#pfmetalrateexch'),
        rate_uom: $('#pfrateuom').val(),
        premium_rate: pfNumber('#pfpremiumrate'),
        premium_exch: pfNumber('#pfpremiumexch'),
        premium_uom: $('#pfpremiumuom').val(),
        rounding: pfNumber('#pfrounding'),
        discount: pfNumber('#pfdiscount'),
        additional_charges: pfNumber('#pfadditionalcharges'),
        cash_payment: pfNumber('#pfcashpayment'),
        other_payment: pfNumber('#pfotherpayment'),
      },
      success:function(data){
        AutoNumeric.getAutoNumericElement('#pfaedmetalrate').set(data.metal_rate_aed);
        AutoNumeric.getAutoNumericElement('#pfaedpremiumrate').set(data.premium_rate_aed);
        AutoNumeric.getAutoNumericElement('#pfmetalvalue').set(data.metal_value);
        AutoNumeric.getAutoNumericElement('#pfpremiumvalue').set(data.premium_value);
        AutoNumeric.getAutoNumericElement('#pftotalamount').set(data.gross_amount);
        AutoNumeric.getAutoNumericElement('#pfgrossamount').set(data.gross_amount);
        AutoNumeric.getAutoNumericElement('#pfnetamount').set(data.net_amount);
        AutoNumeric.getAutoNumericElement('#pfnetamount2').set(data.net_amount);
        AutoNumeric.getAutoNumericElement('#pftabnetamount').set(data.net_amount);
        AutoNumeric.getAutoNumericElement('#pfoutstanding').set(data.outstanding);
        AutoNumeric.getAutoNumericElement('#pftotal').set(data.total);
        AutoNumeric.getAutoNumericElement('#pffootaddcharges').set(pfNumber('#pfadditionalcharges'));
        AutoNumeric.getAutoNumericElement('#pffootcash').set(pfNumber('#pfcashpayment'));
        AutoNumeric.getAutoNumericElement('#pffootother').set(pfNumber('#pfotherpayment'));
      },dataType:"json"
    });
  }

  $(document).on('change keyup','.pfcalc', pfRecalc);

  // a rate definition modal (modals/modalpurchaseratedefinition / modalpurchasepremiumdefinition)
  // stashes its fields into the hidden inputs and refreshes the summary label
  $(document).on('click','.pfdefinitionsave', function(){
    var prefix = $(this).data('prefix');
    var uom = $('#'+prefix+'uom').val();
    var currencyid = $('#'+prefix+'currency').val();
    var currencyabb = $('#'+prefix+'currency option:selected').text();
    var rate = Number(String($('#'+prefix+'rate').val() || '0').replace(/,/g,''));
    var exch = Number(String($('#'+prefix+'exch').val() || '0').replace(/,/g,''));

    if (prefix === 'pfmodalrate') {
      $('#pfrateuom').val(uom);
      $('#pfratecurrency').val(currencyid);
      $('#pfmetalrate').val(rate.toFixed(8));
      $('#pfmetalrateexch').val(exch.toFixed(8));
      $('#pfratesummary').text(rate.toFixed(8)+' '+currencyabb+'@'+exch.toFixed(8)+'/'+uom);
    } else {
      $('#pfpremiumuom').val(uom);
      $('#pfpremiumcurrency').val(currencyid);
      $('#pfpremiumrate').val(rate.toFixed(8));
      $('#pfpremiumexch').val(exch.toFixed(8));
      $('#pfpremiumsummary').text(rate.toFixed(8)+' '+currencyabb+'@'+exch.toFixed(8)+'/'+uom);
    }
    pfRecalc();
  });

  // currency id => abbreviation, for the summary labels and the prefill of a saved voucher
  var pfCurrencyNames = @json($currencies);

  // precompute on load (and the summary labels of a saved voucher)
  @if ($pfRow !== null)
    $('#pfratesummary').text((Number($('#pfmetalrate').val()) || 0).toFixed(8)+' '+pfCurrencyNames[$('#pfratecurrency').val()]+'@'+(Number($('#pfmetalrateexch').val()) || 0).toFixed(8)+'/'+$('#pfrateuom').val());
    $('#pfpremiumsummary').text((Number($('#pfpremiumrate').val()) || 0).toFixed(8)+' '+pfCurrencyNames[$('#pfpremiumcurrency').val()]+'@'+(Number($('#pfpremiumexch').val()) || 0).toFixed(8)+'/'+$('#pfpremiumuom').val());
  @endif
  pfRecalc();

});
</script>
@endpush
