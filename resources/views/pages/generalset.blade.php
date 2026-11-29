{{-- Port of generalset.php.
     PORT-ERA LAYOUT (keep on any re-port): the legacy single long card is laid out in the tabs of
     GeneralsetController::TABS — Company, Tax, Branding & Printing, Accounting, Security, AI Assistant —
     the same tabs, groups, labels and field order as the Filament page (App\Filament\Pages\GeneralSettings),
     modelled on QuickBooks' "Account and settings". Field names are unchanged; one Save posts every tab
     (the AI Assistant tab included) to /generalset. The open tab is the URL hash (#tax), kept across the
     save redirect; a refused save comes back on the tab of the field in error. --}}
@extends('layouts.app')

@use('App\Http\Controllers\Pages\GeneralsetController')
@use('App\Support\ClosingDate')
@use('App\Support\PasswordPolicy')
@use('App\Support\TaxCodeResolver')

@section('content')
  @php
    // after a refused save the form comes back with what was typed (old input)
    $gsOn = fn (string $name, bool $current): bool => session()->hasOldInput() ? (bool) old($name) : $current;
    $gsReq = '<i class="fas fa-chevron-circle-right" style="color:red" title="Required"></i>';
    $closingPasswordSet = ClosingDate::instance()->passwordSet();
    $gsIcons = ['company' => 'fa-building', 'tax' => 'fa-file-invoice-dollar', 'branding' => 'fa-image', 'accounting' => 'fa-calculator', 'security' => 'fa-shield-alt', 'ai' => 'fa-robot'];
    $faviconFile = public_path('favicon.ico');
    $gsBranding = [
        ['field' => 'logo', 'id' => 1, 'label' => 'Logo', 'remove' => 'remove_logo', 'ext' => '.png',
         'uploaded' => GeneralsetController::logoUploaded($logopicid), 'url' => asset('assets/logo/'.$logopicid.'.png'), 'height' => '64px', 'hint' => ''],
        ['field' => 'widelogo', 'id' => 2, 'label' => 'Wide Logo', 'remove' => 'remove_widelogo', 'ext' => '.png',
         'uploaded' => GeneralsetController::logoUploaded($widelogopicid), 'url' => asset('assets/logo/'.$widelogopicid.'.png'), 'height' => '64px', 'hint' => ''],
        ['field' => 'arwidelogo', 'id' => 4, 'label' => 'Arabic Wide Logo', 'remove' => 'remove_arwidelogo', 'ext' => '.png',
         'uploaded' => GeneralsetController::logoUploaded($widelogoarpicid), 'url' => asset('assets/logo/'.$widelogoarpicid.'.png'), 'height' => '64px', 'hint' => ''],
        ['field' => 'favicon', 'id' => 3, 'label' => 'Favicon', 'remove' => 'remove_favicon', 'ext' => '.ico',
         'uploaded' => is_file($faviconFile), 'url' => asset('favicon.ico').'?v='.(is_file($faviconFile) ? filemtime($faviconFile) : 0), 'height' => '32px', 'hint' => 'The small icon of the browser tab.'],
        // Stamp (new): printed by the STAMP button of the invoice, vouchers and return notes (stampurl())
        ['field' => 'stamp', 'id' => 5, 'label' => 'Stamp', 'remove' => 'remove_stamp', 'ext' => '.png',
         'uploaded' => GeneralsetController::logoUploaded($stamppicid), 'url' => stampurl('logo'), 'height' => '96px', 'always' => true,
         'hint' => 'Printed by the STAMP button of invoices, vouchers and return notes, for every branch. Until a stamp is uploaded the built-in stamp is printed (shown here).'],
    ];
  @endphp

  <style>
    .gs-tabs .nav-link { color: #495057; white-space: nowrap; }
    .gs-tabs .nav-link.active { color: #fff; }
    .gs-tabs .nav-link i { width: 1.25em; text-align: center; color: inherit; }
    .gs-group { margin-bottom: 1.5rem; }
    .gs-group > h5 { font-size: 1.05rem; font-weight: 600; border-bottom: 1px solid #dee2e6; padding-bottom: .35rem; margin-bottom: .75rem; }
    .gs-help { color: #6c757d; font-size: .875rem; }
    .gs-preview { height: 110px; display: flex; align-items: center; justify-content: center; background: #f4f6f9; border-radius: .25rem; margin-bottom: .5rem; }
    .gs-preview img { max-width: 100%; }
    .gs-group summary { cursor: pointer; font-weight: 600; }
    .gs-tab-error { display: none; }
    .gs-tabs .nav-link.gs-has-error .gs-tab-error { display: inline-block; }
    /* phones: the tab list becomes one row that scrolls sideways, the page itself does not */
    @media (max-width: 767.98px) {
      .gs-tabs { flex-direction: row !important; flex-wrap: nowrap; overflow-x: auto; margin-bottom: 1rem; }
      .gs-tabs .nav-link { flex: 0 0 auto; }
    }
  </style>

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
    <form method="post" action="{{ url('/generalset') }}" enctype="multipart/form-data" id="generalset-form">
    @csrf
      <input type="hidden" name="active_tab" id="active_tab" value="company">
      <input type="hidden" name="then_remove" id="then_remove" value="">
      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">General</h3>
        </div>
        <div class="card-body">
        <div class="row">

          <div class="col-md-3 col-xl-2">
            <div class="nav flex-column nav-pills gs-tabs" id="gs-tabs" role="tablist" aria-orientation="vertical">
              @foreach (GeneralsetController::TABS as $tabKey => $tabLabel)
                <a class="nav-link @if ($loop->first) active @endif" id="gs-tab-{{ $tabKey }}" data-toggle="pill" data-tab="{{ $tabKey }}"
                   href="#gs-{{ $tabKey }}" role="tab" aria-controls="gs-{{ $tabKey }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                  <i class="fas {{ $gsIcons[$tabKey] }}"></i> {{ $tabLabel }}
                  <span class="badge badge-danger ml-1 gs-tab-error" title="This tab has an error">!</span>
                </a>
              @endforeach
            </div>
          </div>

          <div class="col-md-9 col-xl-10 pl-md-4">
          <div class="tab-content">

          {{-- ================================================================ Company --}}
          <div class="tab-pane fade show active" id="gs-company" role="tabpanel" aria-labelledby="gs-tab-company">
            <p class="gs-help">The legal name and address print on tax invoices and go into the VAT return and the FTA Audit File.</p>
            <div class="row">
              <div class="col-md-6 form-group">
                <label>Company Name</label> {!! $gsReq !!}
                <div class="input-group">
                  <input type="text" class="form-control" name="company_name" value="{{ old('company_name', $company_name) }}" maxlength="100" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                  </div>
                </div>
              </div>

              {{-- PORT-ERA ADDITION (FTA plan F2, App\Support\TaxProfile): legal name in Arabic and address. --}}
              <div class="col-md-6 form-group">
                <label>Company Name (Arabic)</label>
                <div class="input-group">
                  <input type="text" class="form-control" name="company_name_ar" value="{{ old('company_name_ar', $company_name_ar) }}" maxlength="100" dir="rtl" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                  </div>
                </div>
              </div>

              <div class="col-md-6 form-group">
                <label>Website</label>
                <div class="input-group">
                  <input type="text" class="form-control" name="website" value="{{ old('website', $website) }}" maxlength="50" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-globe" style="color:black"></i></span>
                  </div>
                </div>
              </div>

              <div class="col-md-6 form-group">
                <label>Company Address</label>
                <div class="input-group">
                  <textarea class="form-control" name="company_address" maxlength="500" autocomplete="off" rows="2">{{ old('company_address', $company_address) }}</textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-map-marked-alt" style="color:black"></i></span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {{-- ================================================================ Tax --}}
          <div class="tab-pane fade" id="gs-tax" role="tabpanel" aria-labelledby="gs-tab-tax">

            {{-- VAT: TRN and emirate (FTA plan F2) and the defaults of the lines' tax codes (FTA plan F4, App\Support\TaxCodeResolver) --}}
            <div class="gs-group">
              <h5>VAT</h5>
              <p class="gs-help">How lines without VAT are coded (SR, ZR, EX, OS, RC, IG) for the VAT return and the FTA Audit File. Confirm these with your tax agent; the codes are kept on each line when the document is saved.</p>
              <div class="row">
                <div class="col-md-4 form-group">
                  <label>TRN</label>
                  <div class="input-group">
                    <input type="text" class="form-control trngeneralset" name="trn" value="{{ old('trn', $trn) }}" autocomplete="off" inputmode="numeric" placeholder="15 digits" title="15 digits">
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-file-signature" style="color:black"></i></span>
                    </div>
                  </div>
                  <small class="gs-help">15 digits. Leave blank while the company is not VAT registered.</small>
                </div>

                <div class="col-md-4 form-group">
                  <label>Emirate</label>
                  <div class="input-group">
                    <select class="form-control" name="emirate">
                      <option value="">—</option>
                      @foreach (\App\Support\Emirates::LIST as $code => $label)
                        <option value="{{ $code }}" @selected(old('emirate', $emirate) === $code)>{{ $label }}</option>
                      @endforeach
                    </select>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-map-marker-alt" style="color:black"></i></span>
                    </div>
                  </div>
                  <small class="gs-help">Where a branch without its own emirate makes its supplies (VAT return Boxes 1a–1g).</small>
                </div>

                <div class="col-md-4 form-group">
                  <label>VAT Rate (%)</label>
                  <div class="input-group">
                    <input type="number" step="0.000001" class="form-control" name="vat_rate" value="{{ $vat_rate }}" autocomplete="off" readonly>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-percent" style="color:black"></i></span>
                    </div>
                  </div>
                  <small class="gs-help">Read-only.</small>
                </div>

                <div class="col-md-4 form-group">
                  <label>A tax-free sale with no other reason is</label>
                  <select class="form-control" name="vat_tax_free_sales_code">
                    @foreach (['ZR' => 'ZR — Zero Rated', 'OS' => 'OS — Out of Scope', 'EX' => 'EX — Exempt'] as $vatRuleCode => $vatRuleLabel)
                      <option value="{{ $vatRuleCode }}" @selected(old('vat_tax_free_sales_code', TaxCodeResolver::taxFreeSalesCode()) === $vatRuleCode)>{{ $vatRuleLabel }}</option>
                    @endforeach
                  </select>
                  <small class="gs-help">Exports, intra-GCC sales and sales under a buyer's reverse-charge declaration get their own codes first.</small>
                </div>

                <div class="col-md-8 form-group">
                  <div class="custom-control custom-switch mt-md-4">
                    <input type="hidden" name="vat_rc_purchases" value="0">
                    <input type="checkbox" class="custom-control-input" id="vat_rc_purchases" name="vat_rc_purchases" value="1" @checked($gsOn('vat_rc_purchases', TaxCodeResolver::rcPurchases()))>
                    <label class="custom-control-label" for="vat_rc_purchases">We give reverse-charge declarations to our VAT registered gold suppliers</label>
                  </div>
                  <small class="gs-help">Then a tax-free bill from a VAT registered UAE supplier is reverse charge (RC): the company accounts for its VAT.</small>
                </div>
              </div>
            </div>

            {{-- E-invoicing register (App\Support\PostedDocument): documents dated on/after the start date are drafts until posted; posting is final. --}}
            <div class="gs-group">
              <h5>E-invoicing</h5>
              <p class="gs-help">From this date, every invoice, debit note, bill, expense, credit note and debit note that involves VAT is in the e-invoicing register: a draft until it is posted, to be posted within 13 days of its date. A posted document is final for everyone, administrators included: it can no longer be edited, deleted or voided, only corrected with a credit note or debit note.</p>
              <div class="row">
                <div class="col-md-4 form-group">
                  <label>E-invoicing start date</label>
                  <input type="date" class="form-control" name="einvoice_start_date" value="{{ old('einvoice_start_date', \App\Support\PostedDocument::startDate()) }}" autocomplete="off">
                  <small class="gs-help">Leave empty to keep e-invoicing off.</small>
                </div>
              </div>

              {{-- E-invoicing W3 (App\Services\EInvoice\Connection): the shop at the e-invoicing provider. The provider and
                   its API key come from .env (EINVOICE_PROVIDER + the provider's key) and are never entered here. --}}
              @php($gsConn = \App\Support\EInvoiceReceivedUi::connection())
              <p class="gs-help mb-2" id="gs-einvoice-provider"><b>E-invoicing provider</b> — Provider: {{ $gsConn['label'] }}
                <span class="badge {{ $gsConn['mode_class'] }}">{{ $gsConn['mode_label'] }}</span>
                <br>The provider and its API key are set in the server's .env (EINVOICE_PROVIDER and the provider's key), never here.</p>
              <div class="row">
                <div class="col-md-4 form-group">
                  <label>Taxpayer ID at the e-invoicing provider</label>
                  <input type="text" class="form-control" name="einvoice_taxpayer_id" value="{{ old('einvoice_taxpayer_id', $gsConn['taxpayer_id']) }}" maxlength="{{ \App\Services\EInvoice\Connection::MAX_ID }}" autocomplete="off">
                  <small class="gs-help">The shop's id at the provider (shown in its dashboard).</small>
                </div>
                <div class="col-md-4 form-group">
                  <label>Grant ID (optional)</label>
                  <input type="text" class="form-control" name="einvoice_grant_id" value="{{ old('einvoice_grant_id', $gsConn['grant_id']) }}" maxlength="{{ \App\Services\EInvoice\Connection::MAX_ID }}" autocomplete="off">
                  <small class="gs-help">Only when the provider gave the shop a grant (access through an accountant's account).</small>
                </div>
                <div class="col-md-4 form-group d-flex align-items-end">
                  <button type="submit" class="btn btn-outline-primary" id="gs-einvoice-test" formaction="{{ url('/generalset/einvoicetest') }}" formnovalidate>
                    <i class="fas fa-plug"></i> Test connection</button>
                </div>
              </div>
              <small class="gs-help d-block mb-3">Save the IDs first: Test connection uses the saved ones.</small>

              {{-- E-invoicing W0 (App\Support\EInvoiceSettings, PINT-AE code lists): what the e-invoices need from the shop.
                   The provider's API key is never here: it lives in .env. --}}
              @php($gsEinv = \App\Support\EInvoiceSettings::all())
              <p class="gs-help mb-2"><b>Sending e-invoices</b> — sales invoices and credit notes to customers with a TRN are sent as e-invoices (PINT-AE).</p>
              <div class="row">
                <div class="col-md-4 form-group">
                  <label>Shop IBAN</label>
                  <input type="text" class="form-control" name="einvoice_iban" value="{{ old('einvoice_iban', $gsEinv['einvoice_iban']) }}" maxlength="34" autocomplete="off" placeholder="AE + 21 digits">
                  <small class="gs-help">For payment by credit transfer (needed with payment means 30).</small>
                </div>
                <div class="col-md-4 form-group">
                  <label>Default payment means</label>
                  <select class="form-control" name="einvoice_payment_means">
                    @foreach (\App\Support\EInvoiceCodes::PAYMENT_MEANS as $gsMeansCode => $gsMeansName)
                      <option value="{{ $gsMeansCode }}" @selected((string) old('einvoice_payment_means', $gsEinv['einvoice_payment_means']) === (string) $gsMeansCode)>{{ $gsMeansName }}</option>
                    @endforeach
                  </select>
                  <small class="gs-help">UN/CEFACT 4461 code, as the UAE list allows.</small>
                </div>
                <div class="col-md-4 form-group">
                  <label>Default payment terms (days)</label>
                  <input type="number" class="form-control" name="einvoice_payment_terms" min="0" max="{{ \App\Support\EInvoiceSettings::MAX_TERMS }}" step="1" value="{{ old('einvoice_payment_terms', $gsEinv['einvoice_payment_terms']) }}">
                  <small class="gs-help">An invoice's due date is its date + these days unless one is entered on the invoice.</small>
                </div>
                @foreach (\App\Support\EInvoiceSettings::UNITS as $gsUnitColumn => $gsUnitLabel)
                  <div class="col-md-4 form-group">
                    <label>Unit code — {{ strtolower($gsUnitLabel) }}</label>
                    <select class="form-control" name="{{ $gsUnitColumn }}">
                      @foreach (\App\Support\EInvoiceCodes::UNIT_CODES as $gsUnitCode => $gsUnitName)
                        <option value="{{ $gsUnitCode }}" @selected(old($gsUnitColumn, $gsEinv[$gsUnitColumn]) === $gsUnitCode)>{{ $gsUnitName }}</option>
                      @endforeach
                    </select>
                  </div>
                @endforeach
                <div class="col-md-12 form-group">
                  <div class="custom-control custom-switch">
                    <input type="hidden" name="einvoice_send_b2c" value="0">
                    <input type="checkbox" class="custom-control-input" id="einvoice_send_b2c" name="einvoice_send_b2c" value="1" @checked($gsOn('einvoice_send_b2c', $gsEinv['einvoice_send_b2c'] === 1))>
                    <label class="custom-control-label" for="einvoice_send_b2c">Send walk-in (B2C) sales as reporting-only</label>
                  </div>
                  <small class="gs-help">Off: sales and returns to customers without a TRN are not sent (B2C is outside phase 1). On: they are reported to the FTA only.</small>
                </div>
              </div>
            </div>

            {{-- PORT-ERA ADDITION (UAE Corporate Tax, App\Services\CorporateTaxService). --}}
            <div class="gs-group">
              <h5>Corporate Tax</h5>
              <div class="row">
                <div class="col-md-4 form-group">
                  <label>Corporate Tax TRN</label>
                  <input type="text" class="form-control" name="ct_trn" value="{{ old('ct_trn', cfg('ct_trn')) }}" maxlength="30" autocomplete="off">
                  <small class="gs-help">Prints on the Corporate Tax computation.</small>
                </div>

                <div class="col-md-4 form-group">
                  <label>Corporate Tax year starts in</label>
                  <select class="form-control" name="ct_year_start_month">
                    @foreach (\App\Services\CorporateTaxService::monthOptions() as $ctMonth => $ctMonthName)
                      <option value="{{ $ctMonth }}" @selected((int) old('ct_year_start_month', cfg('ct_year_start_month') ?: 1) === $ctMonth)>{{ $ctMonthName }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
              @if (\App\Support\LegacyAccess::allows('vatreport'))
                <a href="{{ url('/corporatetax') }}" class="small"><i class="fas fa-external-link-alt" style="color:inherit"></i> Open the Corporate Tax page</a>
              @endif
            </div>

            {{-- PORT-ERA ADDITION (FTA plan F2): the tax agency / tax agent who files for the company (FTA Audit File); closed while empty. --}}
            <details class="gs-group" @if (filled($tax_agency_name) || filled($tax_agent_name) || filled(old('tax_agency_name')) || filled(old('tax_agent_name'))) open @endif>
              <summary>Tax agent</summary>
              <p class="gs-help mt-2">Only when a tax agency or tax agent files the VAT returns for the company. Goes into the FTA Audit File.</p>
              <div class="row">
                <div class="col-md-6 col-lg-3 form-group">
                  <label>Tax Agency Name</label>
                  <input type="text" class="form-control" name="tax_agency_name" value="{{ old('tax_agency_name', $tax_agency_name) }}" maxlength="100" autocomplete="off">
                </div>
                <div class="col-md-6 col-lg-3 form-group">
                  <label>TAN (Tax Agency Number)</label>
                  <input type="text" class="form-control" name="tan" value="{{ old('tan', $tan) }}" maxlength="20" autocomplete="off">
                </div>
                <div class="col-md-6 col-lg-3 form-group">
                  <label>Tax Agent Name</label>
                  <input type="text" class="form-control" name="tax_agent_name" value="{{ old('tax_agent_name', $tax_agent_name) }}" maxlength="100" autocomplete="off">
                </div>
                <div class="col-md-6 col-lg-3 form-group">
                  <label>TAAN (Tax Agent Approval Number)</label>
                  <input type="text" class="form-control" name="taan" value="{{ old('taan', $taan) }}" maxlength="20" autocomplete="off">
                </div>
              </div>
            </details>
          </div>

          {{-- ================================================================ Branding & Printing --}}
          <div class="tab-pane fade" id="gs-branding" role="tabpanel" aria-labelledby="gs-tab-branding">

            <div class="gs-group">
              <h5>Logos and stamp</h5>
              <p class="gs-help">A new upload replaces the current picture when you save; Remove deletes it.</p>
              <div class="row">
                @foreach ($gsBranding as $b)
                  <div class="col-sm-6 col-xl-4 d-flex">
                    <div class="card card-outline card-secondary w-100">
                      <div class="card-header py-2"><h3 class="card-title">{{ $b['label'] }}</h3></div>
                      <div class="card-body">
                        <div class="gs-preview">
                          @if ($b['uploaded'] || ! empty($b['always']))
                            <img src="{{ $b['url'] }}" alt="{{ $b['label'] }}" style="max-height:{{ $b['height'] }}">
                          @else
                            <span class="gs-help">Nothing uploaded yet.</span>
                          @endif
                        </div>
                        <div class="custom-file">
                          <input type="file" class="custom-file-input generalsettings" name="{{ $b['field'] }}" id="{{ $b['id'] }}">
                          <label class="custom-file-label">Choose file ({{ $b['ext'] }})</label>
                        </div>
                        <div style="text-align:center;color:red" class="labelforfileinput{{ $b['id'] }}">No File Chosen.</div>
                        @if ($b['hint'] !== '')
                          <small class="gs-help d-block">{{ $b['hint'] }}</small>
                        @endif
                        <button type="submit" name="{{ $b['remove'] }}" value="1" formnovalidate
                                class="btn btn-outline-danger btn-sm btn-block mt-2 gs-remove" data-what="the {{ $b['label'] }}"
                                {{ $b['uploaded'] ? '' : 'disabled' }}>
                          <i class="fas fa-trash" style="color:inherit"></i> Remove {{ $b['label'] }}
                        </button>
                      </div>
                    </div>
                  </div>
                @endforeach
              </div>
            </div>

            {{-- Language and country of the printed documents (App\Support\PrintLocale) --}}
            <div class="gs-group">
              <h5>Printing</h5>
              <p class="gs-help">Language and country of the printed invoices, bills, vouchers and statements. Persian prints right to left with Solar Hijri dates; outside the UAE the tax content (Tax Invoice heading, TRN, VAT lines) is left out.</p>
              <div class="row">
                <div class="col-md-6 form-group">
                  <label>Print Language</label> {!! $gsReq !!}
                  <div class="input-group">
                    <select class="form-control" name="print_language" required>
                      @foreach (\App\Support\PrintLocale::LANGUAGES as $value => $label)
                        <option value="{{ $value }}" @selected(old('print_language', \App\Support\PrintLocale::language()) === $value)>{{ $label }}</option>
                      @endforeach
                    </select>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-language" style="color:black"></i></span>
                    </div>
                  </div>
                </div>

                <div class="col-md-6 form-group">
                  <label>Country</label> {!! $gsReq !!}
                  <div class="input-group">
                    <select class="form-control" name="country" required>
                      @foreach (\App\Support\PrintLocale::COUNTRIES as $value => $label)
                        <option value="{{ $value }}" @selected(old('country', \App\Support\PrintLocale::country()) === $value)>{{ $label }}</option>
                      @endforeach
                    </select>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-flag" style="color:black"></i></span>
                    </div>
                  </div>
                </div>
              </div>

              {{-- PORT-ERA ADDITION: the default customer message of the Sales / Purchase Fixing Hedge Voucher
                   (App\Support\HedgeVoucherMessage); the panel's Settings > Printing has it too --}}
              <div class="form-group">
                <label for="hedge_voucher_message">Message on hedge vouchers</label>
                <textarea class="form-control" name="hedge_voucher_message" id="hedge_voucher_message" rows="3" maxlength="1000">{{ old('hedge_voucher_message', (string) cfg('hedge_voucher_message', '')) }}</textarea>
                <small class="gs-help">Printed in a box above the signatures of every Sales / Purchase Fixing Hedge Voucher. A fixing, invoice, bill or opening can change it for its own voucher. Empty = no box.</small>
              </div>

              {{-- PORT-ERA ADDITION (no legacy counterpart): the Invoice Template designer, /invoicetemplate.
                   LegacyAccess is used directly because the layout's $page / $can closures are not in
                   scope inside a child view's @section. --}}
              @if (\App\Support\LegacyAccess::allows('invoicetemplate'))
                <a href="{{ url('/invoicetemplate') }}" class="btn btn-outline-primary btn-sm">
                  <i class="fas fa-file-invoice" style="color:inherit"></i> Open the invoice template designer
                </a>
              @endif
            </div>
          </div>

          {{-- ================================================================ Accounting --}}
          <div class="tab-pane fade" id="gs-accounting" role="tabpanel" aria-labelledby="gs-tab-accounting">

            {{-- Closing date (new, App\Support\ClosingDate) --}}
            <div class="gs-group">
              <h5>Closing date</h5>
              <p class="gs-help">Transactions dated on or before this day and month (every year, once it has passed) are locked; only the closing-date password unlocks them.</p>
              <div class="row">
                <div class="col-md-6 col-lg-3 form-group">
                  <label>Closing Date</label>
                  <div class="input-group">
                    <input type="text" class="form-control" name="closing_date" id="closing_date" value="{{ old('closing_date', ClosingDate::dayMonth($closing_date)) }}" placeholder="dd/mm" autocomplete="off">
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-lock" style="color:black"></i></span>
                    </div>
                  </div>
                  <small class="gs-help">Day and month, every year.</small>
                </div>

                <div class="col-md-6 col-lg-3 form-group">
                  <label>{{ $closingPasswordSet ? 'New Closing-Date Password' : 'Closing-Date Password' }}</label>
                  <div class="input-group">
                    <input type="password" class="form-control" name="closing_password_new" autocomplete="new-password" placeholder="{{ $closingPasswordSet ? 'Blank keeps the current one' : '' }}">
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-key" style="color:black"></i></span>
                    </div>
                  </div>
                </div>

                <div class="col-md-6 col-lg-3 form-group">
                  <label>Confirm Password</label>
                  <div class="input-group">
                    <input type="password" class="form-control" name="closing_password_confirm" autocomplete="new-password">
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-key" style="color:black"></i></span>
                    </div>
                  </div>
                </div>

                @if ($closingPasswordSet)
                <div class="col-md-6 col-lg-3 form-group">
                  <label>Current Closing-Date Password</label>
                  <div class="input-group">
                    <input type="password" class="form-control" name="closing_password_current" autocomplete="off">
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-unlock-alt" style="color:black"></i></span>
                    </div>
                  </div>
                  <small class="gs-help">Needed to close less (an earlier closing date), clear it or change the password.</small>
                </div>
                @endif
              </div>

              <details class="gs-help">
                <summary>More about the closing date</summary>
                <p class="mt-2 mb-0">Day and month only (e.g. 31/12): the closing date applies to every year. Once that day has passed, transactions dated on or before it (that year and every earlier one) cannot be created, edited or deleted without the closing-date password, admins included. A branch can close further with its own closing date (set in the branch).
                  @if ($closingPasswordSet) The current password is needed to close less (an earlier closing date), clear it or change the password. @else Without a password, closed transactions cannot be changed at all. @endif</p>
              </details>
            </div>

            <div class="gs-group">
              <h5>Decimal places</h5>
              <div class="row">
                @foreach ([
                    'exchange_rate_accuracy' => ['Exchange rate', $exchange_rate_accuracy, 'Digits after the decimal point, e.g. 4 → 3.6725'],
                    'weight_accuracy' => ['Weight', $weight_accuracy, 'Digits after the decimal point, e.g. 3 → 1.234'],
                    'amount_accuracy' => ['Amount', $amount_accuracy, 'Digits after the decimal point, e.g. 2 → 1,250.50'],
                ] as $accName => [$accLabel, $accValue, $accHelp])
                  <div class="col-md-4 form-group">
                    <label>{{ $accLabel }}</label> {!! $gsReq !!}
                    <div class="input-group">
                      <input type="number" class="form-control" name="{{ $accName }}" value="{{ old($accName, $accValue) }}" min="0" autocomplete="off" required>
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-sort-numeric-up-alt" style="color:black"></i></span>
                      </div>
                    </div>
                    <small class="gs-help">{{ $accHelp }}</small>
                  </div>
                @endforeach
              </div>
            </div>

            <div class="gs-group">
              <h5>Rates</h5>
              <p class="gs-help">Used by every gold-rate conversion. Read-only.</p>
              <div class="row">
                <div class="col-md-4 form-group">
                  <label>Ounce to grams rate</label>
                  {{-- legacy showed $grams_per_ounce_rate / 0.27218291, i.e. the stored grams per troy ounce --}}
                  <input type="number" step="0.000001" class="form-control" name="grams_per_ounce_rate" value="{{ cfg('grams_per_ounce') }}" autocomplete="off" readonly>
                </div>
                <div class="col-md-4 form-group">
                  <label>USD/AED rate</label>
                  <input type="number" class="form-control" step="0.000001" name="usd_aed_rate" value="{{ $usd_aed_rate }}" autocomplete="off" readonly>
                </div>
              </div>
            </div>
          </div>

          {{-- ================================================================ Security --}}
          <div class="tab-pane fade" id="gs-security" role="tabpanel" aria-labelledby="gs-tab-security">

            <div class="gs-group">
              <h5>Sign-in session</h5>
              <label for="cookie-lifetime">Session timeout (hours)</label> {!! $gsReq !!}
              <div class="row align-items-center">
                <div class="col-2 col-md-1 text-center"><b>1</b></div>
                <div class="col-8 col-md-6">
                  <input type="range" class="form-range custom-range" min="1" max="24" id="cookie-lifetime" name="cookie_lifetime" style="width:100%" value="{{ old('cookie_lifetime', $cookie_lifetime) }}" autocomplete="off" required>
                </div>
                <div class="col-2 col-md-1 text-center"><b>24</b></div>
                <div class="col-12 col-md-4"><span class="gs-help">Signed out after <b id="cookie-lifetime-value">{{ old('cookie_lifetime', $cookie_lifetime) }}</b> hour(s).</span></div>
              </div>
            </div>

            {{-- Port-era (FTA plan F18): the password policy (App\Support\PasswordPolicy) --}}
            <div class="gs-group">
              <h5>Passwords</h5>
              <div class="row">
                @foreach (PasswordPolicy::SETTINGS as $name => [$label, , $min, $max])
                  <div class="col-md-6 col-lg-4 form-group">
                    @if ($min === 0 && $max === 1)
                      <div class="custom-control custom-switch mt-md-4">
                        <input type="hidden" name="{{ $name }}" value="0">
                        <input type="checkbox" class="custom-control-input" id="{{ $name }}" name="{{ $name }}" value="1" @checked($gsOn($name, (bool) PasswordPolicy::setting($name)))>
                        <label class="custom-control-label" for="{{ $name }}">{{ $label }}</label>
                      </div>
                    @else
                      <label>{{ $label }}</label> {!! $gsReq !!}
                      <input type="number" class="form-control" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" value="{{ old($name, PasswordPolicy::setting($name)) }}" required>
                    @endif
                  </div>
                @endforeach
              </div>
            </div>
          </div>

          {{-- ================================================================ AI Assistant --}}
          {{-- PORT-ERA ADDITION (no legacy counterpart): saved by the same Save through
               AisettingsController::saveRequest(). Keep this include on any re-port of generalset.php. --}}
          <div class="tab-pane fade" id="gs-ai" role="tabpanel" aria-labelledby="gs-tab-ai">
            @include('pages.partials.generalset-ai')
          </div>

          </div><!-- /.tab-content -->
          </div>
        </div>
        </div>
        <!-- /.card-body -->
        <div class="card-footer">
        <button class="btn btn-success btn-flat" style="float:right" type="submit" name="save" value="save" id="gs-save">
         Save
        </button>
        </div>
        <!-- /.card-footer-->
      </div>
      </form>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function() {

  // the TRN is not masked: a mask dropped a 16th digit silently; the server refuses anything but 15 digits (TaxProfile::trnError())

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

  $('#cookie-lifetime').on('input change', function () { $('#cookie-lifetime-value').text(this.value); });

  // ---- Tabs (port-era): the open tab is the URL hash (#tax), so a reload or the save redirect comes back to it
  var $form = $('#generalset-form');
  var $tabLinks = $('#gs-tabs a[data-toggle="pill"]');
  var aliases = { 'ai-assistant': 'ai' };

  function showTab(key) {
    key = aliases[key] || key;
    var $link = $tabLinks.filter('[data-tab="' + key + '"]');
    if ($link.length) { $link.tab('show'); }
    return $link.length > 0;
  }

  function tabOfField(el) {
    var pane = $(el).closest('.tab-pane').attr('id') || '';
    return pane.replace(/^gs-/, '');
  }

  function markError(el) {
    var key = tabOfField(el);
    $tabLinks.filter('[data-tab="' + key + '"]').addClass('gs-has-error');
    $(el).closest('details').prop('open', true);
    return key;
  }

  $tabLinks.on('shown.bs.tab', function () {
    var key = $(this).data('tab');
    $('#active_tab').val(key);
    if (history.replaceState) { history.replaceState(null, '', '#' + key); }
  });

  showTab((location.hash || '').replace('#', ''));
  $(window).on('hashchange', function () { showTab((location.hash || '').replace('#', '')); });

  // A refused save: open the tab of the field in error and mark it
  var errorField = @json(session('generalset_error'));
  if (errorField) {
    var $bad = $form.find('[name="' + errorField + '"]').first();
    if ($bad.length) {
      showTab(markError($bad));
      $bad.addClass('is-invalid');
      $bad.closest('.form-group').append($('<div class="invalid-feedback d-block"></div>').text(@json(session('swal')['text'] ?? '')));
    }
  }

  // The browser's own check (required, pattern) on a field in a hidden tab: open that tab first,
  // so the browser can show its message on the field.
  var invalidShown = false;
  $form[0].addEventListener('invalid', function (e) {
    var key = markError(e.target);
    if (!invalidShown) {
      invalidShown = true;
      showTab(key);
      setTimeout(function () { invalidShown = false; e.target.reportValidity && e.target.reportValidity(); }, 200);
    }
  }, true);
  $form.on('input change', '.is-invalid', function () { $(this).removeClass('is-invalid'); });

  // ---- Remove buttons: they submit the form on their own, so unsaved edits elsewhere would be lost
  var snapshot = $form.serialize();
  function isDirty() {
    var filesChosen = $form.find('input[type="file"]').filter(function () { return this.value; }).length > 0;
    return filesChosen || $form.serialize() !== snapshot;
  }

  function submitRemove(btn) {
    $form.find('input.gs-remove-flag').remove();
    $form.append($('<input type="hidden" class="gs-remove-flag" value="1">').attr('name', btn.name));
    if ($(btn).attr('formaction')) { $form.attr('action', $(btn).attr('formaction')); }
    $form[0].submit(); // no browser validation: nothing else is saved
  }

  $form.on('click', '.gs-remove', function (e) {
    e.preventDefault();
    var btn = this, what = $(btn).data('what');
    if (!isDirty()) {
      if (confirm('Are you sure you want to remove ' + what + '?')) { submitRemove(btn); }
      return;
    }
    swal({
      title: 'Unsaved changes',
      text: 'You have unsaved changes. Save them before removing ' + ($(btn).data('kind') === 'policy' ? 'the policy' : 'this image') + '?',
      icon: 'warning',
      buttons: { cancel: 'Cancel', save: { text: 'Save and remove', value: 'save' } },
    }).then(function (value) {
      if (value !== 'save') { return; }
      $('#then_remove').val(btn.name);
      $('#gs-save').trigger('click'); // the normal Save (with its checks), then the removal
      // the submit (if any) has taken the value; a save the browser stopped must not remove later
      setTimeout(function () { $('#then_remove').val(''); }, 0);
    });
  });

});
</script>
@endpush
