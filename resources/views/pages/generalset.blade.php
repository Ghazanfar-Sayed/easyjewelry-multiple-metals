{{-- Port of generalset.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Settings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">
    <form method="post" action="{{ url('/generalset') }}" enctype="multipart/form-data">
    @csrf
      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">General</h3>

          {{-- PORT-ERA ADDITION (no legacy counterpart): link to the Invoice Template designer,
               /invoicetemplate. Keep this on any re-port of generalset.php.
               LegacyAccess is used directly because the layout's $page / $can closures are not in
               scope inside a child view's @section. --}}
          @if (\App\Support\LegacyAccess::allows('invoicetemplate'))
            <div class="card-tools">
              <a href="{{ url('/invoicetemplate') }}" class="btn btn-tool" title="Invoice Templates">
                <i class="fas fa-file-invoice"></i> Invoice Templates
              </a>
            </div>
          @endif
        </div>
        <div class="card-body">


        <div class="row">

          <div class="col-md-4">

                <label>Company Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="company_name" value="{{ $company_name }}" maxlength="100" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-4">

                        <label>Website</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="website"  value="{{ $website }}" maxlength="50" autocomplete="off" >

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-globe" style="color:black"></i></span>
                        </div>
                      </div>


          </div>


        <div class="col-md-4">

                        <label>TRN</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input type="text" class="form-control trngeneralset" name="trn" value="{{ $trn }}" autocomplete="off" pattern="\d{15}" title="15 digits" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-file-signature" style="color:black"></i></span>
                          </div>
                        </div>
                        <small style="color:#6c757d">15 digits. Leave blank while the company is not VAT registered.</small>

        </div>




    </div>
    <br>

        {{-- PORT-ERA ADDITION (FTA plan F2, App\Support\TaxProfile): legal name in Arabic, address and emirate —
             printed on tax invoices and used by the VAT return and the FTA Audit File. Keep on re-port. --}}
        <div class="row">

          <div class="col-md-4">

                <label>Company Name (Arabic)</label>
                <div class="input-group">
                  <input type="text" class="form-control" name="company_name_ar" value="{{ $company_name_ar }}" maxlength="100" dir="rtl" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-4">

                <label>Emirate</label>
                <div class="input-group">
                  <select class="form-control" name="emirate">
                    <option value="">—</option>
                    @foreach (\App\Support\Emirates::LIST as $code => $label)
                      <option value="{{ $code }}" @selected($emirate === $code)>{{ $label }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-map-marker-alt" style="color:black"></i></span>
                  </div>
                </div>
                <small style="color:#6c757d">Where a branch without its own emirate makes its supplies (VAT return Boxes 1a–1g).</small>

          </div>

          <div class="col-md-4">

                <label>Company Address</label>
                <div class="input-group">
                  <textarea class="form-control" name="company_address" maxlength="500" autocomplete="off" style="height:50px">{{ $company_address }}</textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-map-marked-alt" style="color:black"></i></span>
                  </div>
                </div>

          </div>

        </div>
        <br>

        {{-- PORT-ERA ADDITION (FTA plan F2): the tax agency / tax agent who files for the company (FTA Audit File). --}}
        <div class="row">
          <div class="col-md-12" style="color:#6c757d;margin-bottom:6px">
            <b>Tax agent</b> — only when a tax agency or tax agent files the VAT returns for the company.
          </div>

          <div class="col-md-3">
                <label>Tax Agency Name</label>
                <input type="text" class="form-control" name="tax_agency_name" value="{{ $tax_agency_name }}" maxlength="100" autocomplete="off">
          </div>

          <div class="col-md-3">
                <label>TAN (Tax Agency Number)</label>
                <input type="text" class="form-control" name="tan" value="{{ $tan }}" maxlength="20" autocomplete="off">
          </div>

          <div class="col-md-3">
                <label>Tax Agent Name</label>
                <input type="text" class="form-control" name="tax_agent_name" value="{{ $tax_agent_name }}" maxlength="100" autocomplete="off">
          </div>

          <div class="col-md-3">
                <label>TAAN (Tax Agent Approval Number)</label>
                <input type="text" class="form-control" name="taan" value="{{ $taan }}" maxlength="20" autocomplete="off">
          </div>
        </div>
        <br>

        {{-- PORT-ERA ADDITION (FTA plan F4, App\Support\TaxCodeResolver): the defaults of the lines' tax codes. --}}
        <div class="row">
          <div class="col-md-12" style="color:#6c757d;margin-bottom:6px">
            <b>VAT rules</b> — how lines without VAT are coded (SR, ZR, EX, OS, RC, IG) for the VAT return and the FTA Audit File. Confirm these with your tax agent.
          </div>

          <div class="col-md-4">
                <label>A tax-free sale with no other reason is</label>
                <select class="form-control" name="vat_tax_free_sales_code">
                  @foreach (['ZR' => 'ZR — Zero Rated', 'OS' => 'OS — Out of Scope', 'EX' => 'EX — Exempt'] as $vatRuleCode => $vatRuleLabel)
                    <option value="{{ $vatRuleCode }}" @selected(\App\Support\TaxCodeResolver::taxFreeSalesCode() === $vatRuleCode)>{{ $vatRuleLabel }}</option>
                  @endforeach
                </select>
                <small style="color:#6c757d">Exports, intra-GCC sales and sales under a buyer's reverse-charge declaration get their own codes first.</small>
          </div>

          <div class="col-md-8" style="padding-top:32px">
                <input type="hidden" name="vat_rc_purchases" value="0">
                <label style="font-weight:normal"><input type="checkbox" name="vat_rc_purchases" value="1" @checked(\App\Support\TaxCodeResolver::rcPurchases())>
                  We give reverse-charge declarations to our VAT registered gold suppliers (a tax-free bill from one is reverse charge, RC)</label>
          </div>
        </div>
        <br>

        {{-- PORT-ERA ADDITION (UAE Corporate Tax, App\Services\CorporateTaxService). --}}
        <div class="row">
          <div class="col-md-12" style="color:#6c757d;margin-bottom:6px">
            <b>Corporate Tax</b> — the Corporate Tax TRN and the month the tax year starts in (Tax Filing &gt; Corporate Tax).
          </div>

          <div class="col-md-4">
                <label>Corporate Tax TRN</label>
                <input type="text" class="form-control" name="ct_trn" value="{{ cfg('ct_trn') }}" maxlength="30" autocomplete="off">
          </div>

          <div class="col-md-4">
                <label>Corporate Tax year starts in</label>
                <select class="form-control" name="ct_year_start_month">
                  @foreach (\App\Services\CorporateTaxService::monthOptions() as $ctMonth => $ctMonthName)
                    <option value="{{ $ctMonth }}" @selected((int) (cfg('ct_year_start_month') ?: 1) === $ctMonth)>{{ $ctMonthName }}</option>
                  @endforeach
                </select>
          </div>
        </div>
        <br>

        {{-- Language and country of the printed documents (App\Support\PrintLocale) --}}
        <div class="row">

          <div class="col-md-4">

                <label>Print Language</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select class="form-control" name="print_language" required>
                    @foreach (\App\Support\PrintLocale::LANGUAGES as $value => $label)
                      <option value="{{ $value }}" @selected(\App\Support\PrintLocale::language() === $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-language" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-4">

                <label>Country</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select class="form-control" name="country" required>
                    @foreach (\App\Support\PrintLocale::COUNTRIES as $value => $label)
                      <option value="{{ $value }}" @selected(\App\Support\PrintLocale::country() === $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-flag" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-4" style="padding-top:32px;color:#6c757d">
                Persian prints right to left with Solar Hijri dates; outside the UAE the tax content (Tax Invoice heading, TRN, VAT lines) is left out.
          </div>

        </div>
        <br>

        {{-- Closing date (new, App\Support\ClosingDate) --}}
        @php($closingPasswordSet = \App\Support\ClosingDate::instance()->passwordSet())
        <div class="row">

          <div class="col-md-3">

                <label>Closing Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="closing_date" id="closing_date" value="{{ \App\Support\ClosingDate::dayMonth($closing_date) }}" placeholder="dd/mm" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-lock" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-3">

                <label>{{ $closingPasswordSet ? 'New Closing-Date Password' : 'Closing-Date Password' }}</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="password" class="form-control" name="closing_password_new" autocomplete="new-password" placeholder="{{ $closingPasswordSet ? 'Blank keeps the current one' : '' }}">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-key" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-3">

                <label>Confirm Password</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="password" class="form-control" name="closing_password_confirm" autocomplete="new-password">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-key" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          @if ($closingPasswordSet)
          <div class="col-md-3">

                <label>Current Closing-Date Password</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="password" class="form-control" name="closing_password_current" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-unlock-alt" style="color:black"></i></span>
                  </div>
                </div>

          </div>
          @endif

          <div class="col-md-12" style="padding-top:6px;color:#6c757d">
                Closing Date: day and month only (e.g. 31/12) — it applies to every year. Once that day has passed, transactions dated on or before it (that year and every earlier one) cannot be created, edited or deleted without the closing-date password — admins included. A branch can close further with its own closing date (set in the branch).
                @if ($closingPasswordSet) The current password is needed to close less (an earlier closing date), clear it or change the password. @else Without a password, closed transactions cannot be changed at all. @endif
          </div>

        </div>
        <br>




                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="exampleInputFile">Logo</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                            <div class="custom-file">
                                <input type="file" class="custom-file-input generalsettings" name="logo" id="1">
                                <label class="custom-file-label" >Choose file (.png)</label>
                            </div>
                            </div>
                            <div style="text-align:center;color:red" class="labelforfileinput1">
                            No File Chosen.
                          </div>
                            <button type="submit" name="remove_logo" value="1" class="btn btn-danger btn-sm btn-block mt-2"
                                    {{ \App\Http\Controllers\Pages\GeneralsetController::logoUploaded($logopicid) ? '' : 'disabled' }}
                                    onclick="return confirm('Are you sure you want to remove the Logo?');">
                            <i class="fas fa-trash"></i> Remove Logo
                            </button>
                        </div>

                    </div>


                <div class="col-md-3">
                  <div class="form-group">
                    <label for="exampleInputFile">Wide Logo</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <div class="custom-file">
                        <input type="file" class="custom-file-input generalsettings" name="widelogo" id="2">
                        <label class="custom-file-label" >Choose file (.png)</label>
                      </div>
                    </div>
                    <div style="text-align:center;color:red" class="labelforfileinput2">
                            No File Chosen.
                          </div>
                            <button type="submit" name="remove_widelogo" value="1" class="btn btn-danger btn-sm btn-block mt-2"
                                    {{ \App\Http\Controllers\Pages\GeneralsetController::logoUploaded($widelogopicid) ? '' : 'disabled' }}
                                    onclick="return confirm('Are you sure you want to remove the Wide Logo?');">
                            <i class="fas fa-trash"></i> Remove Wide Logo
                            </button>
                  </div>
                </div>

                <div class="col-md-3">
                  <div class="form-group">
                    <label for="exampleInputFile">Wide Logo (Arabic)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <div class="custom-file">
                        <input type="file" class="custom-file-input generalsettings" name="arwidelogo" id="4">
                        <label class="custom-file-label" >Choose file (.png)</label>
                      </div>
                    </div>
                    <div style="text-align:center;color:red" class="labelforfileinput4">
                            No File Chosen.
                          </div>
                            <button type="submit" name="remove_arwidelogo" value="1" class="btn btn-danger btn-sm btn-block mt-2"
                                    {{ \App\Http\Controllers\Pages\GeneralsetController::logoUploaded($widelogoarpicid) ? '' : 'disabled' }}
                                    onclick="return confirm('Are you sure you want to remove the Arabic Wide Logo?');">
                            <i class="fas fa-trash"></i> Remove Arabic Wide Logo
                            </button>
                  </div>
                </div>

                <div class="col-md-3">
                  <div class="form-group">
                    <label for="exampleInputFile">Favicon</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <div class="custom-file">
                        <input type="file" class="custom-file-input generalsettings" name="favicon" id="3">
                        <label class="custom-file-label" >Choose file (.ico)</label>
                      </div>
                    </div>
                    <div style="text-align:center;color:red" class="labelforfileinput3">
                            No File Chosen.
                          </div>
                            <button type="submit" name="remove_favicon" value="1" class="btn btn-danger btn-sm btn-block mt-2"
                                    {{ is_file(public_path('favicon.ico')) ? '' : 'disabled' }}
                                    onclick="return confirm('Are you sure you want to remove the Favicon?');">
                            <i class="fas fa-trash"></i> Remove Favicon
                            </button>
                  </div>
                </div>

                </div>

                {{-- Stamp (new): printed by the STAMP button of the invoice, vouchers and return notes (stampurl()) --}}
                <div class="row">
                <div class="col-md-3">
                  <div class="form-group">
                    <label for="exampleInputFile">Stamp</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <div class="custom-file">
                        <input type="file" class="custom-file-input generalsettings" name="stamp" id="5">
                        <label class="custom-file-label" >Choose file (.png)</label>
                      </div>
                    </div>
                    <div style="text-align:center;color:red" class="labelforfileinput5">
                            No File Chosen.
                          </div>
                            <button type="submit" name="remove_stamp" value="1" class="btn btn-danger btn-sm btn-block mt-2"
                                    {{ \App\Http\Controllers\Pages\GeneralsetController::logoUploaded($stamppicid) ? '' : 'disabled' }}
                                    onclick="return confirm('Are you sure you want to remove the Stamp?');">
                            <i class="fas fa-trash"></i> Remove Stamp
                            </button>
                  </div>
                </div>

                <div class="col-md-3" style="text-align:center">
                    <img src="{{ stampurl('logo') }}" alt="Stamp" style="max-height:110px;max-width:100%">
                </div>

                <div class="col-md-6" style="padding-top:32px;color:#6c757d">
                    Printed by the STAMP button of invoices, vouchers and return notes, for every branch.
                    Until a stamp is uploaded the built-in stamp is printed.
                </div>
                </div>



                <div class="row">

                              <div class="col-md-4">
                                          <label>Exchange Rate Accuracy</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                      <div class="input-group">
                                        <input type="number" class="form-control" name="exchange_rate_accuracy" value="{{ $exchange_rate_accuracy }}" autocomplete="off" required>

                                        <div class="input-group-append">
                                          <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                                        </div>
                                      </div>
                              </div>

                              <div class="col-md-4">
                                          <label>Weight Accuracy</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                      <div class="input-group">
                                        <input type="number" class="form-control" name="weight_accuracy" value="{{ $weight_accuracy }}" autocomplete="off" required>

                                        <div class="input-group-append">
                                          <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                                        </div>
                                      </div>
                              </div>

                              <div class="col-md-4">
                                          <label>Amount Accuracy</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                      <div class="input-group">
                                        <input type="number" class="form-control" name="amount_accuracy" value="{{ $amount_accuracy }}" autocomplete="off" required>

                                        <div class="input-group-append">
                                          <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                                        </div>
                                      </div>
                              </div>


                </div>


                <div class="row">

                              <div class="col-md-4">
                                          <label>VAT Rate (%)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                      <div class="input-group">
                                        <input type="number" step="0.000001" class="form-control" name="vat_rate" value="{{ $vat_rate }}" autocomplete="off" required readonly>

                                        <div class="input-group-append">
                                          <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                                        </div>
                                      </div>
                              </div>

                              <div class="col-md-4">
                                          <label>Ounce To Grams Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                      <div class="input-group">
                                        <input type="number" step="0.000001" class="form-control" name="grams_per_ounce_rate" value="{{ $grams_per_ounce_rate / 0.27218291 }}" autocomplete="off" required readonly>

                                        <div class="input-group-append">
                                          <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                                        </div>
                                      </div>
                              </div>

                              <div class="col-md-4">
                                          <label>USD/AED Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                      <div class="input-group">
                                        <input type="number" class="form-control" step="0.000001" name="usd_aed_rate" value="{{ $usd_aed_rate }}" autocomplete="off" required readonly>

                                        <div class="input-group-append">
                                          <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                                        </div>
                                      </div>
                              </div>

                </div>


                <label>Timeout (Hours)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="range">
                  <div class="row">
                    <div class="col-md-2" style="text-align:center">
                      <b>1 Hour</b>
                    </div>
                    <div class="col-md-8">
                    <input type="range" class="form-range" min="1" max="24" id="cookie-lifetime" name="cookie_lifetime" style="width:100%" value="{{ $cookie_lifetime }}" autocomplete="off" required>
                    </div>
                    <div class="col-md-2" style="text-align:center">
                      <b>24 Hours</b>
                    </div>
                  </div>
                </div>

                {{-- Port-era (FTA plan F18): the password policy (App\Support\PasswordPolicy) --}}
                <h5 class="mt-4">Passwords</h5>
                <div class="row">
                  @foreach (\App\Support\PasswordPolicy::SETTINGS as $name => [$label, , $min, $max])
                    <div class="col-md-4 form-group">
                      @if ($min === 0 && $max === 1)
                        <input type="hidden" name="{{ $name }}" value="0">
                        <label style="font-weight:normal"><input type="checkbox" name="{{ $name }}" value="1" @checked(\App\Support\PasswordPolicy::setting($name))> {{ $label }}</label>
                      @else
                        <label>{{ $label }}</label>
                        <input type="number" class="form-control" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" value="{{ \App\Support\PasswordPolicy::setting($name) }}" required>
                      @endif
                    </div>
                  @endforeach
                </div>



        </div>
        <!-- /.card-body -->
        <div class="card-footer">
        <button class="btn btn-success btn-flat" style="float:right"  type="submit" name="save" value="save">
         Save
        </button>
        </div>
        <!-- /.card-footer-->
      </div>
      </form>
      <!-- /.card -->

      {{-- PORT-ERA ADDITION (no legacy counterpart): the AI Assistant card, a form of its own posting to
           /generalset/ai (AisettingsController). Keep this include on any re-port of generalset.php. --}}
      @include('pages.partials.generalset-ai')

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function() {

  $('.trngeneralset').mask('999999999999999');

  // Closing date (new): day and month only (dd/mm), blank = none
  $('#closing_date').mask('99/99');


  $('.generalsettings').on('change', function() {

    var filename = $(this).val();
    var extension = filename.substr(filename.indexOf('.'));


    if($(this).attr("id") != 3){

      if ($(this).val() != "" && extension == ".png"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","green");
      $(".labelforfileinput"+$(this).attr("id") ).text("File Chosen.");
    }else if ($(this).val() != "" && extension != ".png"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","red");
      $(".labelforfileinput"+$(this).attr("id") ).text("Wrong File Extension.");
      $(this).val("");
    }

    }else{

      if ($(this).val() != "" && extension == ".ico"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","green");
      $(".labelforfileinput"+$(this).attr("id") ).text("File Chosen.");
    }else if ($(this).val() != "" && extension != ".ico"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","red");
      $(".labelforfileinput"+$(this).attr("id") ).text("Wrong File Extension.");
      $(this).val("");
    }

    }


  });

});
</script>
@endpush
