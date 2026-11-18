{{-- PORT-ERA ADDITION (FTA plan F5, App\Support\BillImport): the import details of a purchase bill on the
     classic Enter / Edit Bill pages. $bill: the stored tbl_bill row on the edit pages, null on the enter pages.
     Keep on any re-port of enterbill*.php / editbill*.php. --}}
@php($importBill = $bill ?? null)
<div class="col-md-12" style="margin-top:4px">
  <a data-toggle="collapse" href="#billimportfields" role="button" aria-expanded="false" style="font-size:90%">
    <i class="fas fa-ship"></i> Import details (customs)
    @if ($importBill && trim((string) ($importBill->customs_declaration_no ?? '')) !== '')
      — {{ $importBill->customs_declaration_no }}
    @endif
  </a>
</div>
<div class="col-md-12 collapse @if ($importBill && trim((string) ($importBill->customs_declaration_no ?? '')) !== '') show @endif" id="billimportfields">
  <div class="row">
    <div class="col-md-4">
      <label>Customs Declaration / Permit No. <small class="text-muted">(at most 20 characters)</small></label>
      <input class="form-control" name="customsdeclarationno" autocomplete="off" value="{{ $importBill->customs_declaration_no ?? '' }}">
    </div>
    <div class="col-md-4">
      <label>Import VAT Paid at Customs (AED)</label>
      <input type="number" step="0.01" class="form-control" name="importvatpaid" placeholder="0 or more" autocomplete="off" value="{{ ($importBill && (float) $importBill->import_vat_paid != 0) ? number_format((float) $importBill->import_vat_paid, 2, '.', '') : '' }}">
    </div>
    <div class="col-md-4">
      <label>Country of Origin</label>
      <select class="form-control" name="countryoforigin">
        <option value="">—</option>
        @foreach (\App\Support\Countries::LIST as $originCode => $originName)
          <option value="{{ $originCode }}" @selected(($importBill->country_of_origin ?? '') === $originCode)>{{ $originName }}</option>
        @endforeach
      </select>
    </div>
  </div>
</div>
