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

  {{-- header in three columns, the WinGold Next arrangement (supplier | document | rate and dates),
       labels beside their fields; the app's own colours and components --}}
  <div class="row">

    {{-- left: supplier, its currency, its balance --}}
    <div class="col-lg-5">
      <div class="form-group row mb-2">
        <label class="col-sm-3 col-form-label text-sm-right" for="pfparty"><span id="pfpartylabel">Supplier</span> <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-9">
          <div class="input-group">
            <select class="form-control party" name="party" id="pfparty" autocomplete="off" required {{ $pfDisabled }}>
              <option value="" disabled @selected($pfVal('party') === null)><span id="pfpartyplaceholder">Select Supplier</span></option>
              @foreach ($parties as $value => $label)
                <option value="{{ $value }}" @selected((int) $pfVal('party', 0) === (int) $value)>{{ $label }}</option>
              @endforeach
            </select>
            <div class="input-group-append">
              <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
            </div>
          </div>
          <div class="clearfix mt-1">@include('partials.add-party-button')@include('partials.add-party-hint')</div>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-3 col-form-label text-sm-right" for="pfcurrencyabb">Currency <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-9">
          <div class="input-group">
            <input class="form-control" id="pfcurrencyabb" value="{{ fetchcurrencyabb($pfVal('currency')) }}" disabled>
            <div class="input-group-append">
              <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
            </div>
          </div>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-3 col-form-label text-sm-right">Party Balance</label>
        <div class="col-sm-9">
          {{-- "AED 1,350,488.23 Dr · SILVER : GMS 0.000 Dr" (Dr = the supplier owes us), filled on supplier / item type change --}}
          <p class="form-control-plaintext mb-0" id="pfpartybalanceline">&mdash;</p>
        </div>
      </div>
    </div>

    {{-- middle: the document --}}
    <div class="col-lg-4">
      <div class="form-group row mb-2">
        <label class="col-sm-5 col-form-label text-sm-right" for="pfcurrency">Document Currency <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-7">
          <select class="form-control" name="currency" id="pfcurrency" required {{ $pfDisabled }}>
            @foreach ($currencies as $value => $label)
              <option value="{{ $value }}" @selected((int) $pfVal('currency', $pfPrimaryCurrency) === (int) $value)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-5 col-form-label text-sm-right" for="pfdocnumber">Document No <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-7">
          <input type="text" class="form-control" id="pfdocnumber" value="{{ $docnumber }}" autocomplete="off" readonly>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-5 col-form-label text-sm-right" for="pfreferencenumber">Reference No</label>
        <div class="col-sm-7">
          <input type="text" class="form-control" name="referencenumber" id="pfreferencenumber" autocomplete="off" value="{{ $pfVal('reference_number') }}" {{ $pfReadonly ? 'readonly' : '' }}>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-5 col-form-label text-sm-right" for="pftermsofpayment">Terms of Payment</label>
        <div class="col-sm-7">
          <input type="text" class="form-control" name="termsofpayment" id="pftermsofpayment" autocomplete="off" value="{{ $pfVal('terms_of_payment') }}" {{ $pfReadonly ? 'readonly' : '' }}>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-5 col-form-label text-sm-right" for="pffixingtype">Fixing Type <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-7">
          <select class="form-control" name="fixingtype" id="pffixingtype" {{ $pfDisabled }}>
            <option value="1" @selected((int) $pfVal('fixing_type', 1) === 1)>Normal</option>
            <option value="2" @selected((int) $pfVal('fixing_type', 1) === 2)>Hedge</option>
          </select>
        </div>
      </div>
      <div class="form-group row mb-2">
        {{-- the Buy / Sell position, like /fixmetal's Buy (Currency to Metal) / Sell (Metal to Currency) --}}
        <label class="col-sm-5 col-form-label text-sm-right" for="pfposition">Position <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-7">
          <select class="form-control" name="position" id="pfposition" {{ $pfDisabled }}>
            <option value="1" @selected((int) $pfVal('position', 1) !== 2)>Buy (Currency to Metal)</option>
            <option value="2" @selected((int) $pfVal('position', 1) === 2)>Sell (Metal to Currency)</option>
          </select>
        </div>
      </div>
    </div>

    {{-- right: the document's exchange rate and the dates --}}
    <div class="col-lg-3">
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right text-nowrap" for="pfexchangerate">@ <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-6">
          <input type="text" class="form-control autonumericexchangerate" name="exchangeratepurchasefixing" id="pfexchangerate" autocomplete="off" title="Exchange Rate" value="{{ $pfNum($pfVal('exchangerate', 1), (int) $exchange_rate_accuracy) }}" required {{ $pfReadonly ? 'readonly' : '' }}>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right text-nowrap" for="pfdate">Document Date <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
        <div class="col-sm-6">
          <input type="text" class="form-control" name="date" id="pfdate" autocomplete="off" placeholder="dd/mm/yyyy" value="{{ $pfDateVal($pfVal('date')) }}" required {{ $pfReadonly ? 'readonly' : '' }}>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right text-nowrap" for="pfreferencedate">Reference Date</label>
        <div class="col-sm-6">
          <input type="text" class="form-control" name="referencedate" id="pfreferencedate" autocomplete="off" placeholder="dd/mm/yyyy" value="{{ $pfDateVal($pfVal('reference_date')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
        </div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right text-nowrap" for="pfduedate">Due Date</label>
        <div class="col-sm-6">
          <input type="text" class="form-control" name="duedate" id="pfduedate" autocomplete="off" placeholder="dd/mm/yyyy" value="{{ $pfDateVal($pfVal('due_date')) }}" {{ $pfReadonly ? 'readonly' : '' }}>
        </div>
      </div>
    </div>

  </div>

  {{-- the tabs (WinGold: Item / Additional Charges Detail / Payment Detail) --}}
  <div class="card card-primary card-outline card-outline-tabs mt-2">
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

          {{-- Item Type | Rate (definition) | Premium Rate (definition) in one line --}}
          <div class="row align-items-center mb-3">
            <div class="col-lg-4">
              <div class="form-group row mb-0">
                <label class="col-sm-4 col-form-label text-sm-right" for="pfmetal">Item Type <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
                <div class="col-sm-8">
                  <select class="form-control" name="pfmetal" id="pfmetal" required {{ $pfDisabled }}>
                    @foreach ($metaloptions as $value => $label)
                      <option value="{{ $value }}" @selected((int) \App\Support\Metal::normalise($pfVal('metal_type_id')) === (int) $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
            </div>
            <div class="col-lg-4 d-flex align-items-center">
              <button type="button" class="btn btn-info btn-sm rounded-circle mr-2" data-toggle="modal" data-target="#pfratedefinitionmodal" title="Metal Rate Definition" aria-label="Metal Rate Definition" {{ $pfDisabled }}><i class="fas fa-angle-down"></i></button>
              <b class="mr-2">Rate</b>
              <span id="pfratesummary"></span>
            </div>
            <div class="col-lg-4 d-flex align-items-center">
              <button type="button" class="btn btn-info btn-sm rounded-circle mr-2" data-toggle="modal" data-target="#pfpremiumdefinitionmodal" title="Premium Rate Definition" aria-label="Premium Rate Definition" {{ $pfDisabled }}><i class="fas fa-angle-down"></i></button>
              <b class="mr-2">Premium Rate</b>
              <span id="pfpremiumsummary"></span>
            </div>
          </div>

          {{-- the Gross Weight | Rate | Amount box --}}
          <div class="border rounded p-3 mb-3">
            <div class="row">
              <div class="col-lg-4">
                <div class="text-center font-weight-bold border-bottom pb-1 mb-2">Gross Weight</div>
                <div class="form-group row mb-2">
                  <label class="col-sm-4 col-form-label text-sm-right" for="pfgrossweight">(GMS) <i class="fas fa-chevron-circle-right" style="color:red"></i></label>
                  <div class="col-sm-8">
                    <div class="input-group">
                      <input type="text" class="form-control autonumericweight pfcalc" name="grossweight" id="pfgrossweight" autocomplete="off" title="Gross Weight (GMS)" value="{{ $pfNum($pfVal('gross_weight'), (int) $weight_accuracy) }}" required {{ $pfReadonly ? 'readonly' : '' }}>
                      <div class="input-group-append"><span class="input-group-text"><b>g</b></span></div>
                    </div>
                  </div>
                </div>
                {{-- stones come off the gross weight (the WinGold Item Details popup); the net is the metal --}}
                <div class="form-group row mb-2">
                  <label class="col-sm-4 col-form-label text-sm-right" for="pfstoneweight">Stone Wt.</label>
                  <div class="col-sm-8">
                    <div class="input-group">
                      <input type="text" class="form-control autonumericweight pfcalc" name="stoneweight" id="pfstoneweight" autocomplete="off" title="Stone Weight (GMS)" value="{{ $pfNum($pfVal('stone_weight', 0), (int) $weight_accuracy) }}" {{ $pfReadonly ? 'readonly' : '' }}>
                      <div class="input-group-append"><span class="input-group-text"><b>g</b></span></div>
                    </div>
                  </div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-4 col-form-label text-sm-right" for="pfnetweight">Net Wt.</label>
                  <div class="col-sm-8">
                    <div class="input-group">
                      <input type="text" class="form-control autonumericweight" id="pfnetweight" title="Net Weight (GMS): gross less the stones" value="{{ $pfNum($pfVal('net_weight', $pfVal('gross_weight')), (int) $weight_accuracy) }}" readonly>
                      <div class="input-group-append"><span class="input-group-text"><b>g</b></span></div>
                    </div>
                  </div>
                </div>
              </div>
              <div class="col-lg-4">
                <div class="text-center font-weight-bold border-bottom pb-1 mb-2">Rate</div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pfaedmetalrate">Metal Rate (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericrate8" id="pfaedmetalrate" value="{{ $pfNum($pfVal('metal_rate_aed'), 8) }}" readonly></div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pfaedpremiumrate">Premium Rate (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericrate8" id="pfaedpremiumrate" value="{{ $pfNum($pfVal('premium_rate_aed'), 8) }}" readonly></div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pfstonerate">Stone Rate (AED/g)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericrate8 pfcalc" name="stonerate" id="pfstonerate" autocomplete="off" title="Stone Rate (AED per gram)" value="{{ $pfNum($pfVal('stone_rate', 0), 8) }}" {{ $pfReadonly ? 'readonly' : '' }}></div>
                </div>
              </div>
              <div class="col-lg-4">
                <div class="text-center font-weight-bold border-bottom pb-1 mb-2">Amount</div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pfmetalvalue">Metal Value (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfmetalvalue" value="{{ $pfNum($pfVal('metal_value')) }}" readonly></div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pfpremiumvalue">Premium Value (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfpremiumvalue" value="{{ $pfNum($pfVal('premium_value')) }}" readonly></div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pfstonevalue">Stone Value (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfstonevalue" value="{{ $pfNum($pfVal('stone_value', 0)) }}" readonly></div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pftotalamount">Total Amount (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pftotalamount" value="{{ $pfNum($pfVal('gross_amount')) }}" readonly></div>
                </div>
                <div class="form-group row mb-2">
                  <label class="col-sm-6 col-form-label text-sm-right" for="pftabnetamount">Net Amount (AED)</label>
                  <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pftabnetamount" value="{{ $pfNum($pfVal('net_amount')) }}" readonly></div>
                </div>
              </div>
            </div>
          </div>

          {{-- Buyer | Notes --}}
          <div class="row">
            <div class="col-lg-5">
              <div class="form-group row mb-2">
                <label class="col-sm-3 col-form-label text-sm-right" for="pfbuyer">Buyer</label>
                <div class="col-sm-9">
                  <select class="form-control" name="buyer" id="pfbuyer" {{ $pfDisabled }}>
                    <option value="" selected>Select Buyer</option>
                    @foreach ($parties as $value => $label)
                      <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
            </div>
            <div class="col-lg-7">
              <div class="form-group row mb-2">
                <div class="col-sm-2 col-form-label text-sm-right">
                  <div class="form-check d-inline-block">
                    <input type="checkbox" class="form-check-input" id="pfnotescheck" {{ $pfDisabled }}>
                    <label class="form-check-label" for="pfnotescheck">Notes</label>
                  </div>
                </div>
                <div class="col-sm-10">
                  <textarea class="form-control" name="memo" id="pfmemo" rows="3" {{ $pfReadonly ? 'readonly' : '' }}>{{ $pfVal('memo') }}</textarea>
                </div>
              </div>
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
            <div class="col-lg-4">
              <div class="form-group row mb-2">
                <label class="col-sm-6 col-form-label text-sm-right" for="pfadditionalcharges">Add. Charges (AED)</label>
                <div class="col-sm-6"><input type="text" class="form-control autonumericamount pfcalc" name="additionalcharges" id="pfadditionalcharges" autocomplete="off" value="{{ $pfNum($pfVal('additional_charges')) }}" {{ $pfReadonly ? 'readonly' : '' }}></div>
              </div>
            </div>
          </div>
        </div>

        {{-- Payment Detail --}}
        <div class="tab-pane fade" id="pftabpayment" role="tabpanel">
          <div class="row">
            <div class="col-lg-4">
              <div class="form-group row mb-2">
                <label class="col-sm-6 col-form-label text-sm-right" for="pfcashpayment"><span id="pfcashlabel">Cash Payment</span> (AED)</label>
                <div class="col-sm-6"><input type="text" class="form-control autonumericamount pfcalc" name="cashpayment" id="pfcashpayment" autocomplete="off" value="{{ $pfNum($pfVal('cash_payment')) }}" {{ $pfReadonly ? 'readonly' : '' }}></div>
              </div>
            </div>
            <div class="col-lg-4">
              <div class="form-group row mb-2">
                <label class="col-sm-6 col-form-label text-sm-right" for="pfotherpayment"><span id="pfotherlabel">Other Payment</span> (AED)</label>
                <div class="col-sm-6"><input type="text" class="form-control autonumericamount pfcalc" name="otherpayment" id="pfotherpayment" autocomplete="off" value="{{ $pfNum($pfVal('other_payment')) }}" {{ $pfReadonly ? 'readonly' : '' }}></div>
              </div>
            </div>
            <div class="col-lg-4">
              {{-- the bank the Other (Bank Wire) payment goes from, like enterbill's payment footer --
                   its tbl_transaction_currency row's bank_account, so the bank balance goes down --}}
              <div class="form-group row mb-2">
                <label class="col-sm-3 col-form-label text-sm-right" for="pfotherbank">Bank</label>
                <div class="col-sm-9">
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
    </div>
  </div>

  {{-- footer in three columns like WinGold: pure weight | the amounts | the payments
       (WinGold shows Net Amount twice, kept for an exact match) --}}
  <div class="row">
    <div class="col-lg-4">
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfpureweight">Actual Pure Wt. (GMS)</label>
        <div class="col-sm-6">
          <div class="input-group">
            <input type="text" class="form-control autonumericweight pfcalc" name="pureweight" id="pfpureweight" autocomplete="off" value="{{ $pfNum($pfVal('pure_weight'), (int) $weight_accuracy) }}" {{ $pfReadonly ? 'readonly' : '' }}>
            <div class="input-group-append"><span class="input-group-text"><b>g</b></span></div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfgrossamount">Gross Amount (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfgrossamount" value="{{ $pfNum($pfVal('gross_amount')) }}" readonly></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfrounding">Rounding Amount (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount pfcalc" name="rounding" id="pfrounding" autocomplete="off" value="{{ $pfNum($pfVal('rounding')) }}" {{ $pfReadonly ? 'readonly' : '' }}></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfdiscount">Discount (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount pfcalc" name="discount" id="pfdiscount" autocomplete="off" value="{{ $pfNum($pfVal('discount')) }}" {{ $pfReadonly ? 'readonly' : '' }}></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pffootaddcharges">Add. Charges (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pffootaddcharges" value="{{ $pfNum($pfVal('additional_charges')) }}" readonly></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfnetamount">Net Amount (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfnetamount" value="{{ $pfNum($pfVal('net_amount')) }}" readonly></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfnetamount2">Net Amount (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfnetamount2" value="{{ $pfNum($pfVal('net_amount')) }}" readonly></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pffootcash">Cash Payment (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pffootcash" value="{{ $pfNum($pfVal('cash_payment')) }}" readonly></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pffootother">Other Payment (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pffootother" value="{{ $pfNum($pfVal('other_payment')) }}" readonly></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pfoutstanding">Outstanding (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pfoutstanding" value="{{ $pfNum($pfVal('outstanding')) }}" readonly></div>
      </div>
      <div class="form-group row mb-2">
        <label class="col-sm-6 col-form-label text-sm-right" for="pftotal">Total Amount (AED)</label>
        <div class="col-sm-6"><input type="text" class="form-control autonumericamount" id="pftotal" value="{{ $pfNum($pfVal('total')) }}" readonly></div>
      </div>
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
        pfMoneyBalance = Number(data[2]) || 0;
        pfMoneyAbb = data[4] || '';
        pfBalanceLine();
        pfRecalc();
      },dataType:"json"
    });
  });

  // the "Party Balance" line under the supplier, WinGold style: "AED 1,350,488.23 Dr · SILVER : GMS 0.000 Dr"
  // (Dr = the supplier owes us, Cr = we owe them); the grams are the voucher's metal only
  var pfMoneyBalance = null, pfMoneyAbb = '';
  function pfDrCr(value, decimals){
    var v = Number(value) || 0;
    return Math.abs(v).toLocaleString('en-US', {minimumFractionDigits: decimals, maximumFractionDigits: decimals}) + (v < 0 ? ' Cr' : ' Dr');
  }
  function pfBalanceLine(){
    var pid = $('#pfparty').val();
    if (!pid || pfMoneyBalance === null) { $('#pfpartybalanceline').html('&mdash;'); return; }
    $.ajax({
      url:"{{ url('/ajax/ajaxpartymetalbal') }}",
      method:"get",
      data:{id:pid, metal:$('#pfmetal').val()},
      success:function(data){
        $('#pfpartybalanceline').text(pfMoneyAbb+' '+pfDrCr(pfMoneyBalance, amount_accuracy)+'  ·  '+String(data.metal || '').toUpperCase()+' : GMS '+pfDrCr(data.grams, weight_accuracy));
      },dataType:"json"
    });
  }
  $('#pfmetal').on('change', pfBalanceLine);

  function pfNumber(selector){
    var el = AutoNumeric.getAutoNumericElement(selector);
    return el ? el.getNumber() : Number(String($(selector).val() || '0').replace(/,/g,''));
  }

  // every computed figure comes from the server (App\Support\PurchaseFixingMath): the page shows
  // exactly what a save would write
  function pfRecalc(){
    // stones come off the gross weight; Actual Pure Wt. defaults to the net (metal) weight while its box is empty
    var gross = pfNumber('#pfgrossweight');
    var stone = pfNumber('#pfstoneweight');
    var net = Math.round((gross - stone) * 1000) / 1000;
    var pure = $('#pfpureweight').val() !== '' ? pfNumber('#pfpureweight') : net;

    $.ajax({
      url:"{{ url('/ajax/ajaxpurchasefixingcalc') }}",
      method:"post",
      data:{
        weight: pure,
        gross_weight: gross,
        stone_weight: stone,
        stone_rate: pfNumber('#pfstonerate'),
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
        AutoNumeric.getAutoNumericElement('#pfstonevalue').set(data.stone_value);
        AutoNumeric.getAutoNumericElement('#pfnetweight').set(data.net_weight);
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

  // the position (Buy / Sell, like /fixmetal) swaps Supplier ↔ Customer and Payment ↔ Receipt
  function pfPositionLabels(){
    var sell = Number($('#pfposition').val()) === 2;
    $('#pfpartylabel').text(sell ? 'Customer' : 'Supplier');
    $('#pfpartyplaceholder').text(sell ? 'Select Customer' : 'Select Supplier');
    $('#pfcashlabel').text(sell ? 'Cash Receipt' : 'Cash Payment');
    $('#pfotherlabel').text(sell ? 'Other Receipt' : 'Other Payment');
  }
  $(document).on('change', '#pfposition', pfPositionLabels);
  pfPositionLabels();

  // precompute on load (and the summary labels of a saved voucher)
  @if ($pfRow !== null)
    $('#pfratesummary').text((Number($('#pfmetalrate').val()) || 0).toFixed(8)+' '+pfCurrencyNames[$('#pfratecurrency').val()]+'@'+(Number($('#pfmetalrateexch').val()) || 0).toFixed(8)+'/'+$('#pfrateuom').val());
    $('#pfpremiumsummary').text((Number($('#pfpremiumrate').val()) || 0).toFixed(8)+' '+pfCurrencyNames[$('#pfpremiumcurrency').val()]+'@'+(Number($('#pfpremiumexch').val()) || 0).toFixed(8)+'/'+$('#pfpremiumuom').val());
  @endif
  pfRecalc();

  // a saved voucher (edit / view) shows its supplier's balance line straight away
  if ($('#pfparty').val()) {
    $.ajax({
      url:"{{ url('/ajax/ajaxgetpartybal') }}",
      method:"get",
      data:{id:$('#pfparty').val()},
      success:function(data){ pfMoneyBalance = Number(data[2]) || 0; pfMoneyAbb = data[4] || ''; pfBalanceLine(); },
      dataType:"json"
    });
  }

});
</script>
@endpush
