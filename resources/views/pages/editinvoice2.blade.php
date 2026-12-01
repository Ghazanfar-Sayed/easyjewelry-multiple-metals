{{-- Port of editinvoice2.php (legacy file is byte-identical to editinvoice1.php) --}}
@extends('layouts.app')
@php($branch = $pagebranch) {{-- the global view composer overrides $branch with the session branch; restore the invoice's branch --}}

@section('content')
<form type="action" method="post" action="{{ url('/editinvoice2?id='.$id) }}">
  <x-edit-guard doc="invoice" />
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Sales</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
        <div class="row">

                <div class="col-md-1">
                  <h3 class="card-title">Edit Invoice</h3>
                </div>

                <div class="col-md-2">
                  <select class="form-control" name="invoiceterm" id="invoiceterm" style="width:100%;float:right;margin-left:1%;display:none" required>
                      <option value="" disabled selected>Select Term</option>
                      <option value="1">Cash</option>
                      <option value="2">Credit/Debit Card</option>
                      <option value="3">Zelle</option>
                      <option value="4">Cheque</option>
                      <option value="5">Bank Wire</option>
                  </select>
                </div>

                <div class="col-md-2">
                    <select class="form-control" name="invoicetype" id="invoicetype" style="width:100%;float:right;margin-left:1%" required>
                          <option value="" disabled selected>Select Type</option>
                          <option value="1">Unfix</option>
                          <option value="2">Fix</option>
                      </select>
                </div>

                <div class="col-md-2">
                  <select class="form-control" name="invoicehedgetype" id="invoicehedgetype" style="width:100%;float:right;margin-left:1%" required>
                      <option value="" disabled selected>Select Type</option>
                      <option value="1">Hedge</option>
                      <option value="2">W/O Hedge</option>
                  </select>
                </div>

                <div class="col-md-2">
                  <select class="form-control" name="invoicetax" id="invoicetax" style="width:100%;float:right;margin-left:1%" required>
                          <option value="" disabled selected>Select Taxation</option>
                          <option value="1">Tax</option>
                          <option value="2">Tax-Free</option>
                  </select>
                </div>

                <div class="col-md-2">
                  <select class="form-control" name="invoicesalesman" id="invoicesalesman" style="width:100%;float:right" required>
                          <option value="" disabled>Select Salesman</option>
                          {!! fetchselectsalesman($sessionbranch, $roweditinvoice->salesman ?? null) !!}
                  </select>
                </div>

                <div class="col-md-1">
                  <h3 class="card-title" style="float:right"><b><span class="branchnameeditinvoice">{{ fetchbranchname($branch) }}</span></b></h3>
                  <input style="display:none" name="editinvoicebranch" value="{{ $branch }}"/>
                  @include('partials.document-metal-badge', ['metalLabel' => $invoicemetallabel, 'metalChangeable' => false])
                </div>

                </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Invoice #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="invoicenumber" id="invoicenumber" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
                  <label>Invoice Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="invoicerefnumber" id="invoicerefnumber" value="" autocomplete="off">
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
          </div>

          <div class="col-md-2" style="visibility:hidden">
              <label>Rate (g)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)" autocomplete="off" @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>AED</b></span>
                  </div>
                </div>
          </div>

          <div class="col-md-2" style="visibility:hidden">
            <label>Exchanage Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate" placeholder="Exchange Rate ($/AED)" value="{{ number_format((float) $usd_aed_rate, (int) $exchange_rate_accuracy) }}" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>$/AED</b></span>
                  </div>
            </div>
          </div>

          <div class="col-md-2">
            @include('partials.invoice-metal-rate', ['invoicemetal' => $invoicemetal ?? null, 'invoicemetalrate' => $invoicemetalrate ?? null])
{{-- an invoice of a metal other than Gold: Rate (Ounce) stays, hidden, posting what it always did (App\Support\InvoiceMetalRate) --}}
<div @if (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) style="display:none" @endif>
<label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)" autocomplete="off" @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                  </div>
                </div>
</div>
          </div>

          </div>

        <br>

        <div class="row">

        <div class="col-md-4">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          {{-- FTA plan R1.3: the date of supply --}}
          @include('partials.supply-date', ['supplyDate' => $roweditinvoice->supply_date ?? null, 'col' => 'col-md-2'])
          {{-- E-invoicing W0: the payment due date (blank = date + payment terms) --}}
          @include('partials.due-date', ['dueDate' => $roweditinvoice->due_date ?? null, 'col' => 'col-md-2'])

          <div class="col-md-4">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select class="form-control party" name="party" id="party" autocomplete="off" required>
                      <option value="" disabled selected>Select Party</option>
                      {!! fetchselectparty($branch) !!}
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>
            </div>

            <div class="col-md-4">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input class="form-control" name="currencyabb" id="currencyabb" value="{{ fetchcurrencyabb($roweditinvoice->currency) }}" required disabled>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>
                  <input style="display:none" name="currency" id="currency" value="{{ $roweditinvoice->currency }}">
          </div>
            </div>

            <div class="col-md-3" style="display:none">
            <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input class="form-control autonumericexchangerate" name="exchangerateeditinvoice" id="exchangerateeditinvoice" type="text" autocomplete="off" value="{{ $roweditinvoice->exchangerate }}" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
            </div>

        </div>

        <br>
        <br>

        <table id="table" class="table table-bordered tablemain">
          <thead>
            <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Pure Weight</th>
            <th>Subtotal Making</th>
            <th>Subtotal</th>
            <th>VAT</th>
            <th>Total</th>
            <th>
                <a class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i class="fas fa-plus"></i></a>
            </th>
          </thead>
        </table>

        <br>

        <div class="row">
        <div class="col-md-3">
          <label>Total Quantity</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumeric" name="totalquantityshow" id="totalquantityshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>
          </div>

        <div class="col-md-3">
          <label>Total Gross Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshow" id="totalgweightshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>

          <div class="col-md-3">
          <label>Total Pure Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshow" id="totalpweightshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>

          <div class="col-md-3">
          <label>Subtotal </label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="subtotalamountshow" id="subtotalamountshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>

          <label>VAT</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="vatamountshow" id="vatamountshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>

          <label>Rounding</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="roundingamount" id="roundingamount" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>

          <label>Total </label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalamountshow" id="totalamountshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>
          </div>
        </div>

        <label>Payment</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <br>
        <br>

        <div>
        <table id="tablepayment" class="table table-bordered">
          <thead>
            <th>Method</th>
            <th>Bank</th>
            <th>Amount</th>
            <th>
                <a class="btn btn-success btnaddpayment" name="addpayment" role="button" style="width:100%"><i class="fas fa-plus"></i></a>
            </th>
          </thead>
        </table>
        </div>

        <div class="row">
        <div class="col-md-3"></div>
        <div class="col-md-3"></div>

        <div class="col-md-3">
        <label>Apply Credit</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="credit" id="credit" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><div class="creditamount"></div>&nbsp;&nbsp;<div class="currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></div></span>
                  </div>
          </div>
        </div>

        <div class="col-md-3">
          <label>Total Payment</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalpaymentshow" id="totalpaymentshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>
        </div>

        <br><br><br>

        </div>
        <!-- /.card-body -->

        {{-- the customer message of this document's hedge voucher (only while Hedge is chosen) --}}
        <div class="px-3">@include('partials.hedge-voucher-message', ['hedge' => '#invoicehedgetype', 'stored' => $roweditinvoice->print_message ?? null])</div>

        <div class="card-footer">
          <button type="submit" class="btn btn-success btn-flat" id="saveeditinvoice" name="saveeditinvoice" style="float:right">Save</button>
        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

</form>
@endsection

@push('scripts')
{{--
  NOTE: the legacy editinvoice1.php script ends exactly here — the '.btnaddpayment' handler builds its
  row HTML but never appends it, and there is no '.btnadd' handler or field pre-fill. Ported as-is.
--}}
<script>
$(document).ready(function() {

  var role = {{ (int) $rowuser->role }};

  $(".party").selectize();

  $('.party').on('change', function() {
    var pid = $(this).val();

    $.ajax({
      url: "{{ url('/ajax/ajaxgetpartybal') }}",
      method: "get",
      data: { id: pid },
      success: function(data) {
        $("#partynamepartybalance").html("<h4><b>" + data[0] + "</b></h4>");
        $(".currency_abbpartybalance").html("<b>" + data[4] + "</b>");

        if (data[2] < 0) {
          $('#credit').attr("readonly", false);
          AutoNumeric.getAutoNumericElement('#credit').update({ maximumValue: Number(Math.abs(data[2])) });
          $('.creditamount').html(Math.abs(data[2]));
        } else {
          $('#credit').attr("readonly", "readonly");
          AutoNumeric.getAutoNumericElement('#credit').set(0);
          $('.creditamount').html("");
        }

        $('#currency').val(data[3]);
        $('#currencyabb').val(data[4]);
        $(".currency_abbchange").html("<b>" + data[4] + "</b>");
        AutoNumeric.getAutoNumericElement('#exchangerateeditinvoice').set(data[5]);
        $('#exchangerateeditinvoice').change();
      },
      dataType: "json"
    });
  });

  $('#date').datepicker({
    todayBtn: "linked",
    autoclose: true,
    todayHighlight: true,
    format: 'dd/mm/yyyy',
  });

  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};

  const autonumeric = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    minimumValue: 0,
    decimalPlaces: 0
  };

  AutoNumeric.multiple(".autonumeric", null, autonumeric);

  const autonumericexchangerate = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    minimumValue: 0,
    decimalPlaces: exchange_rate_accuracy,
  };

  AutoNumeric.multiple(".autonumericexchangerate", null, autonumericexchangerate);

  const autonumericweight = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    minimumValue: 0,
    decimalPlaces: weight_accuracy,
  };

  AutoNumeric.multiple(".autonumericweight", null, autonumericweight);

  const autonumericamount = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    decimalPlaces: amount_accuracy,
  };

  AutoNumeric.multiple(".autonumericamount", null, autonumericamount);

  var countpayment = 0;
  $(document).on('click', '.btnaddpayment', function() {
    countpayment++;

    var html = '';
    html += '<tbody>';
    html += '<tr style="border-bottom:2px solid green">';
    html += '<td><select class="form-control paymentmethod' + countpayment + '" name="paymentmethod[]" required><option value="" disabled selected>Select Method</option> <option value="1">Cash</option><option value="2">Credit/Debit Card</option><option value="3">Zelle</option><option value="4">Cheque</option><option value="5">Bank Wire</option> </select></td>';
    html += '<td><select class="form-control paymentbank' + countpayment + '" name="paymentbank[]" required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount($branch, 1) !!}</select></td>';
    html += '<td><input type="text" class="form-control paymentamount autonumericamountrowpayment' + countpayment + '" name="paymentamount[]" autocomplete="off"></td>';
  });
});
</script>
@endpush
