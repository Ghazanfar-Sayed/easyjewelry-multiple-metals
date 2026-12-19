{{-- Port of createinvoice.php --}}
@extends('layouts.app')

@push('head')
<style>
@media screen and (max-width: 600px) {
  body #table {
    display: flex;
    flex-wrap: nowrap;
    justify-content: center;
  }

  #table tr {
    display: flex;
    flex-direction: column;
  }

  #table td {
    white-space: nowrap;
  }
}
</style>
@endpush

@section('content')
<form type="action" method="post"  action="{{ url()->full() }}" >
@csrf
{{-- e-invoicing W3: opened from a received e-invoice (banner, header pre-filled, linked on save) --}}
@include('partials.einvoice-received-banner', ['receivedPrefill' => $receivedPrefill ?? null, 'receivedType' => 'invoice',
    'receivedBranch' => $pagebranch ?? $branch ?? null, 'receivedRate' => '#exchangeratecreateinvoice'])

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
                <h1>Metal Sales</h1>
          </div>
          <div class="col-sm-6">

                @include('partials.partybalance')
                            <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addpartymodal" data-backdrop="static" data-keyboard="false">Add Party</button>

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

              <h3 class="card-title">Create Invoice</h3>


            </div>

            <div class="col-md-2">

              <select class="form-control" name="invoiceterm" id="invoiceterm" style="width:100%;float:right;margin-left:1%;display:none" required>
                  <option value="" disabled>Select Method</option>
                  <option value="1" selected>Cash</option>
                  <option value="2">Credit/Debit Card</option>
                  <option value="3">Zelle</option>
                  <option value="4">Cheque</option>
                  <option value="5">Bank Wire</option>
              </select>

            </div>

            <div class="col-md-2">
                <select class="form-control" name="invoicetype" id="invoicetype" style="width:100%;float:right;margin-left:1%" required >
                      <option value="" disabled >Select Type</option>
                      <option value="1" >Unfix</option>
                      <option value="2" selected>Fix</option>
                  </select>

            </div>

            <div class="col-md-2">
                <select class="form-control" name="invoicehedgetype" id="invoicehedgetype" style="width:100%;float:right;margin-left:1%;" required>
                      <option value="" disabled >Select Type</option>
                      <option value="1" >Hedge</option>
                      <option value="2" selected>W/O Hedge</option>
                  </select>

            </div>

            <div class="col-md-2">

            <select class="form-control" name="invoicetax" id="invoicetax"  style="width:100%;float:right;margin-left:1%"  required>
                      <option value="" disabled>Select Taxation</option>
                      <option value="1" selected>Tax</option>


                      <option value="2" {{ $taxfreeselected }}>Tax-Free</option>
            </select>


            </div>


            <div class="col-md-2">

            <select class="form-control" name="invoicesalesman" id="invoicesalesman"  style="width:100%;float:right"  required>
                      <option value="" disabled selected>Select Salesman</option>
                      {!! fetchselectsalesman($sessionbranch, defaultsalesman($sessionbranch)) !!}
              </select>

            </div>

            <div class="col-md-1">
              <h3 class="card-title" style="float:right"><b><span class="branchnamecreateinvoice">{{ fetchbranchname($branch) }}</span></b></h3>
              <input style="display:none" name="createinvoicebranch" value="{{ $branch }}"/>
              <input type="hidden" name="{{ \App\Support\DocumentMetal::INPUT_INVOICE }}" value="{{ $invoicemetal ?? '' }}"/>{{-- DocumentMetal: the invoice's one metal (?metal=) --}}
              @include('partials.document-metal-badge', ['metalLabel' => $invoicemetal !== null ? \App\Support\Metal::label($invoicemetal) : null, 'metalChangeable' => count($invoicemetaloptions) > 1])
            </div>

        </div>




        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Invoice #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="number" class="form-control" name="invoicenumber" id="invoicenumber"  value="{{ $invoicenumber }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
               <label>Invoice Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="invoicerefnumber" id="invoicerefnumber"  value="" autocomplete="off" >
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
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>AED</b></span>
                  </div>
                </div>

        </div>




          <div class="col-md-2" style="visibility:hidden">
          <label>Exchanage Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate"  placeholder="Exchange Rate ($/AED)" value="{{ number_format((float) $usd_aed_rate, (int) $exchange_rate_accuracy) }}"  autocomplete="off" required>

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
                  <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" readonly @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                    @include('partials.karat-link')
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
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          {{-- FTA plan R1.3: the date of supply --}}
          @include('partials.supply-date', ['supplyDate' => null, 'col' => 'col-md-2'])
          {{-- E-invoicing W0: the payment due date (blank = date + payment terms) --}}
          @include('partials.due-date', ['dueDate' => null, 'col' => 'col-md-2'])

            <div class="col-md-4">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control party"  name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>
            </div>

            <div class="col-md-4">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency">
          </div>
            </div>


            <div class="col-md-3" style="display:none">
            <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control autonumericexchangerate" name="exchangeratecreateinvoice" id="exchangeratecreateinvoice" type="text" autocomplete="off" value="1"   required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
            </div>






        </div>


        <br>
        <br>
        <div >
        <table id="table" class="table table-bordered tablemain" >
          <thead>
          <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Stone Wt</th>
            <th>Pure Weight</th>
            <th>Unit Making</th>
            <th>Total Making</th>
            <th>Subtotal</th>
            <th>VAT</th>
            <th>Total</th>


            <th>
                <a  class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
            </th>
          </thead>

        </table>
        </div>


        <br>

        <div class="row">
        <div class="col-md-3">
          <label>Total Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumeric" name="totalquantityshow" id="totalquantityshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>
          </div>

        <div class="col-md-3">
          <label>Total Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshow" id="totalgweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>
          <div class="col-md-3">
          <label>Total Pure Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshow" id="totalpweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          {{-- stones (App\Support\Stones): grams inside the gross weight, their value apart from the metal and the making --}}
          <label>Total Stone Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" id="totalstoneweightshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          <label>Total Stone Value</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" id="totalstonevalueshow" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
          </div>



          <div class="col-md-3">

          <label>Subtotal</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="subtotalamountshow" id="subtotalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
          <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="vatamountshow" id="vatamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>

          <label>Rounding</label>   <i class="fas fa-chevron-circle-right" style="color:red;"></i>
                <div class="input-group" >
                  <input type="text" class="form-control autonumericamount" name="roundingamount" id="roundingamount"   autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>



          <label>Total </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalamountshow" id="totalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
          </div>
        </div>

        <label>Payment</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <br>
        <br>
        <div >
        <table id="tablepayment" class="table table-bordered">
          <thead>
          <th>Method</th>
            <th>Bank</th>
            <th>Amount</th>
            <th>
                <a  class="btn btn-success btnaddpayment" name="addpayment" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
            </th>
          </thead>

        </table>
        </div>

        <div class="row">
        <div class="col-md-3">
                    </div>
        <div class="col-md-3">
                    </div>
        <div class="col-md-3">
        <label>Apply Credit</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="credit" id="credit"     autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><div class="creditamount"></div>&nbsp&nbsp<div class="currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></div></span>
                  </div>
          </div>
                    </div>
        <div class="col-md-3">
          <label>Total Payment</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalpaymentshow" id="totalpaymentshow"     autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
          </div>


                    </br>
                    </br>
                    </br>


        </div>
        <!-- /.card-body -->

        {{-- the customer message of this document's hedge voucher (only while Hedge is chosen) --}}
        <div class="px-3">@include('partials.hedge-voucher-message', ['hedge' => '#invoicehedgetype', 'stored' => null])</div>

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="savecreateinvoice" name="savecreateinvoice" style="float:right">Save</button>
        {{-- FTA plan R1.1: change the tax code of a line, with a reason --}}
        @include('partials.line-tax-codes', ['kind' => 'invoice', 'taxField' => 'invoicetax'])

        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

</form>
{{-- App\Support\DocumentMetal: choose the branch, then the invoice's metal (?branch=&metal=) --}}
@include('modals.modalchoosebranchmetal', ['wizardUrl' => url('/createinvoice'), 'wizardBranch' => $pagebranch, 'wizardMetalNeeded' => $invoicemetalneeded])
@endsection

@push('scripts')
{{-- the Item Details pop-up of a line (like WinGold), outside the page's <form> --}}
@include('partials.item-details-modal', ['taxField' => 'invoicetax', 'exchangeField' => 'exchangeratecreateinvoice', 'makingInBase' => false])
@include('partials.document-metal-lines-js', ['lineMetal' => $invoicemetal, 'lineDocument' => 'invoice'])
@include('partials.pull-from-branch-js')
<script>
$(document).ready (function (){

  var role  = {{ (int) $role }};
  var party  = @json((string) request()->query('party', ''));
  var barcode  = @json((string) request()->query('barcode', ''));



  var branch = {{ $branch != null ? (int) $branch : 0 }};

  // no branch yet, or its metal still to be chosen: modals/modalchoosebranchmetal opens by itself (Branch, then Metal type)




  $(".party").selectize();

  // lines of another branch's barcodes: asked on save, transferred with the invoice
  ejPullFromBranch.guard($('#savecreateinvoice').closest('form').get(0), @json((string) fetchbranchname($branch)));

  $('.party').on('change', function() {

                var pid = $(this).val();


                $.ajax({

                          url:"{{ url('/ajax/ajaxgetpartybal') }}",
                          method:"get",
                          data:{id:pid},
                          success:function(data){
                            $("#partynamepartybalance").html("<h4><b>"+data[0]+"</b></h4>");
                            $(".currency_abbpartybalance").html("<b>"+data[4]+"</b>");

                            AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
                            AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);


                            if(data[2] < 0){
                              $('#credit').attr("readonly", false);
                              AutoNumeric.getAutoNumericElement('#credit').update({ maximumValue: Number(Math.abs(data[2])) });
                              $('.creditamount').html(Math.abs(data[2]));
                            }else{
                              $('#credit').attr("readonly", "readonly");
                              AutoNumeric.getAutoNumericElement('#credit').set(0);
                              $('.creditamount').html("");
                            }

                            $('#currency').val(data[3]);
                            $('#currencyabb').val(data[4]);
                            $(".currency_abbchange").html("<b>"+data[4]+"</b>");
                            AutoNumeric.getAutoNumericElement('#exchangeratecreateinvoice').set(data[5]);
                            $("#exchangeratecreateinvoice").change();

                          },dataType:"json"

                    })




   });

   if(party != ""){
    $(".party").data('selectize').setValue(party);
   }



  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());


  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};



  const autonumeric= {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : 0
     };

  AutoNumeric.multiple(".autonumeric",null, autonumeric);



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

  var countpayment  = 0
  $(document).on('click','.btnaddpayment', function(){

    countpayment ++;

            var html='';
            html+='<tbody>';

            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select class="form-control paymentmethod paymentmethod'+countpayment+'" name="paymentmethod[]" required><option value="" disabled selected>Select Method</option> <option value="1">Cash</option><option value="2">Credit/Debit Card</option><option value="3">Zelle</option><option value="4">Cheque</option><option value="5">Bank Wire</option> </select></td>';
            html+='<td><select class="form-control paymentbank paymentbank'+countpayment+'" name="paymentbank[]" required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount($branch, 1) !!}</select></td>';
            html+='<td ><input type="text"   class="form-control  paymentamount autonumericamountrowpayment'+countpayment+'" name="paymentamount[]" autocomplete="off" placeholder="Amount"    required/></td>';
            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a></td>';

            html+='</tr>';

            html+='</tbody>';


            $('#tablepayment').append(html);


            AutoNumeric.multiple(".autonumericamountrowpayment"+countpayment,null, autonumericamount);
            $('.paymentmethod'+countpayment).selectize({ maxItems: '1' });
            $('.paymentbank'+countpayment).selectize({ maxItems: '1' });





  });

  var count  = 0
  $(document).on('click','.btnadd', function(){

            count ++;

            var html='';
            html+='<tbody>';

            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select class="form-control pid pid'+count+' " name="productdetailsid[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>'
            if(barcode != ""){
                html+='<option value="'+barcode+'">'+barcode+'</option>';
            }
            html+='{!! getavailableitems($branch, 0, $invoicemetal) !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required readonly tabindex="-1"></td>';
            html+='<td><input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity" min="0"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            // stones (App\Support\Stones): Stone Wt comes off the gross weight (the pure weight is the net × purity); the Stone Rate per
            // gram (base currency) and the Stone Value (weight × rate ÷ exchange rate, apart from the metal and the making, never taxed)
            // are typed / shown in the Item Details pop-up (partials/item-details-modal): hidden inputs here, posted as before
            html+='<td><input type="text" class="form-control pstoneweight autonumericweightrow'+count+'" name="productstoneweight[]" autocomplete="off" placeholder="Stone Wt"><small class="text-muted pnetweight"></small><small class="text-muted d-block pstonevaluehint"></small>'
              +'<input type="text" class="form-control pstonerate autonumericamountrow'+count+'" name="productstonerate[]" autocomplete="off" tabindex="-1" style="display:none">'
              +'<input type="text" class="form-control pstonevalue autonumericamountrow'+count+'" name="productstonevalue[]" autocomplete="off" tabindex="-1" readonly style="display:none"></td>';
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';

            html+='<td><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"    readonly></td>';
            html+='<td > <input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Total Making"   readonly ></td>';
            html+='<td ><input type="text"   class="form-control psubtotal autonumericamountrow'+count+'" name="productsubtotal[]" autocomplete="off" placeholder="Subtotal"  required ></td>';
            html+='<td ><input type="text"   class="form-control pvat autonumericamountrow'+count+'" name="productvat[]" autocomplete="off" placeholder="VAT"   readonly></td>';
            html+='<td ><input type="text"   class="form-control ptotal autonumericamountrow'+count+'" name="producttotal[]" autocomplete="off" placeholder="Total"  required ></td>';
            html+='<td><a class="btn btn-info btn-sm ej-item-details-open mb-1" role="button" title="Item Details" style="width:100%"><i class="fas fa-gem"></i></a><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" class="ptaxable"><input style="display:none"  class="pidreal" name="item_id[]"/><input style="display:none" class="pbarcodeable" name="productbarcodeable[]"><input style="display:none" class="pkarat"><input style="display:none" class="pmetaltype"> <input style="display:none" class="pgroupable" name="productgroupable[]"><input style="display:none" class="pgroupableachgweight"/ ></td>';

            html+='</tr>';

            html+='</tbody>';

            $('#table').append(html);



            $('.pid'+count).selectize({ maxItems: '1', onType: ejPullFromBranch.onType(branch), onChange: ejPullFromBranch.onChange() });

            AutoNumeric.multiple(".autonumericrow"+count,null, autonumeric);
            AutoNumeric.multiple(".autonumericweightrow"+count,null, autonumericweight);
            AutoNumeric.multiple(".autonumericamountrow"+count,null, autonumericamount);




            $(".pid").on('change' , function(e){

            var text =$(this).children("option:selected" ).text();
            var pid = $(this).val();
            var tbody=$(this).parent().parent().parent();
            var rowcount = tbody.find(".pid").attr("id");





              var duplicatecount = 0;

              $(".pid").each(function () {


                var thistbody=$(this).parent().parent().parent();


                  if($(this).val() == pid && thistbody.find('.pbarcodeable').val() == 1){
                    duplicatecount++;
                  }

              });

              if(duplicatecount > 0){
                    $('.pid'+rowcount).data('selectize').setValue('',false);
                    swal("Please try again !", "Item Already Selected", "error");
                    return;
              }


              $('.pid'+rowcount).data('selectize').lock();


              if( text[0] == '*' && text[text.length- 1]== '*'){

                var ptype = 7;
                $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype,metal:ejDocumentMetal.id},
                      success:function(data){
                        if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }   // App\Support\DocumentMetal: of another metal

                        tbody.find('.pdesc').val(data['description']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['actual_purity']);
                        tbody.find('.ptaxable').val(data['taxable']);
                        tbody.find('.pkarat').val(data['karat'] || '');   // karat rate of this line (navbar)
                        tbody.find('.pmetaltype').val(data['metal_type_id'] || '');   // its metal: only a Gold line takes a karat rate
                        tbody.find('.pidreal').val(data['id']);
                        tbody.find('.pbarcodeable').val(2);
                        window.ejItemDetails.autoOpen(tbody);   // a non-barcode item: its Item Details pop-up, like WinGold (a scanned piece does not open it)


                      }

                  })

              }else{

                var ptype = 8;
                var itemid = 0;


                $.ajax({
                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype,metal:ejDocumentMetal.id},
                      success:function(data){
                        if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }   // App\Support\DocumentMetal: of another metal

                            var ptype = 7;
                                  $.ajax({

                                      url:"{{ url('/ajax/ajaxedit') }}",
                                      method:"get",
                                      data:{id:data['item_id'],type:ptype,metal:ejDocumentMetal.id},
                                      success:function(data){

                                            if (data['groupable'] == 1){

                                                  var ptype = 8;
                                                        $.ajax({

                                                              url:"{{ url('/ajax/ajaxedit') }}",
                                                              method:"get",
                                                              data:{id:pid,type:ptype,metal:ejDocumentMetal.id},
                                                              success:function(data){
                                                                if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }   // App\Support\DocumentMetal: of another metal

                                                                tbody.find('.pdesc').val(data['description']);
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['purity']);

                                                                tbody.find('.ptaxable').val(data['taxable']);
                                                                tbody.find('.pkarat').val(data['karat'] || '');   // karat rate of this line (navbar)
                                                                tbody.find('.pmetaltype').val(data['metal_type_id'] || '');   // its metal: only a Gold line takes a karat rate
                                                                tbody.find('.pidreal').val(data['item_id']);
                                                                tbody.find('.pbarcodeable').val(1);
                                                                tbody.find('.pgroupable').val(1);


                                                                    $.ajax({

                                                                          url:"{{ url('/ajax/ajaxgetgroupableitemdetails') }}",
                                                                          method:"get",
                                                                          data:{id:data['id']},
                                                                          dataType : "json",
                                                                          success:function(data){

                                                                            AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').set(data[0]);
                                                                            AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({ maximumValue: Number(data[0]) });

                                                                            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(data[1]);
                                                                            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(data[2]);
                                                                            tbody.find(".pgroupableachgweight").val( Number(data[1]) / Number(data[0]) )

                                                                          }

                                                                    })



                                                              }

                                                        })






                                             }else{


                                                    var ptype = 8;
                                                        $.ajax({

                                                              url:"{{ url('/ajax/ajaxedit') }}",
                                                              method:"get",
                                                              data:{id:pid,type:ptype,metal:ejDocumentMetal.id},
                                                              success:function(data){
                                                                if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }   // App\Support\DocumentMetal: of another metal

                                                                tbody.find('.pdesc').val(data['description']);
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['purity']);
                                                                tbody.find('.pqty').attr("readonly",true);
                                                                tbody.find('.pgweight').attr("readonly",true);
                                                                tbody.find('.pqty').attr("tabindex","-1");
                                                                tbody.find('.pgweight').attr("tabindex","-1");

                                                                tbody.find('.ptaxable').val(data['taxable']);
                                                                tbody.find('.pkarat').val(data['karat'] || '');   // karat rate of this line (navbar)
                                                                tbody.find('.pmetaltype').val(data['metal_type_id'] || '');   // its metal: only a Gold line takes a karat rate
                                                                tbody.find('.pidreal').val(data['item_id']);
                                                                tbody.find('.pbarcodeable').val(1);
                                                                tbody.find('.groupable').val(2);


                                                                AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').set(1);
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(data['gweight']);
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(data['pweight']);
                                                                // the piece's stones (App\Support\Stones): its stone weight, and its stone cost per gram as the rate to start from
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pstoneweight').set(data['stone_weight'] || 0);
                                                                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pstonerate').set(data['stone_rate'] || 0);
                                                                tbody.find('.pstoneweight').attr("readonly",true).attr("tabindex","-1");
                                                                tbody.find('.pstonerate').trigger('change');

                                                              }

                                                        })


                                             }


                                             }

                                      })


                      }

                  })




              }



             });




              $(".pqty").on('change keyup' , function(e){


                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                var val = tbody.find('.pgroupableachgweight').val().replace(/,/g,'') * tbody.find('.pqty').val().replace(/,/g,'');
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(val);
                tbody.find(".pgweight").trigger("change");

             });

             $(".pgweight,.ppurity,.pstoneweight").on('change keyup' , function(e){


                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                // the gold is the net weight: gross − stones (App\Support\Stones)
                var stoneweight = window.ejNum(tbody.find('.pstoneweight').val());
                var netweight = Math.max(0, window.ejNum(tbody.find('.pgweight').val()) - stoneweight);
                tbody.find('.pnetweight').text(stoneweight > 0 ? 'Net ' + netweight.toFixed(weight_accuracy) + ' g' : '');
                var val = netweight * window.ejNum(tbody.find('.ppurity').val());

                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(val);

             });




              $(".psubtotal").on('change keyup' , function(e){

                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");


                var vat_rate = {{ $vat_rate }};
                if($('#invoicetax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                          vat_rate = 0;
                }

                var vat =  ($(this).val().replace(/,/g,'') - stoneValue(tbody)) * (vat_rate / 100); // never on the stones
                var total = Number(vat) + Number($(this).val().replace(/,/g,''))


                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotal').set(total);

                });

                $(".ptotal").on('change keyup' , function(e){

                    var tbody = $(this).parent().parent().parent();
                    var rowcount = tbody.find(".pid").attr("id");


                    var vat_rate = {{ $vat_rate }};
                    if($('#invoicetax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                            vat_rate = 0;
                    }

                    var subtotal =  (Number($(this).val().replace(/,/g,'')) + (vat_rate / 100) * stoneValue(tbody)) / ( 1+ (vat_rate / 100) ); // the stones untaxed
                    var vat = Number($(this).val().replace(/,/g,'')) -  Number(subtotal);

                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.psubtotal').set(subtotal);
                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);

                });





  });






          $(document).on('change keyup','#invoicetax', function(){

            var vat_rate = {{ $vat_rate }};


            $(".tablemain").find('tbody').each(function () {

                var tbody = $(this);

                var rowcount  = tbody.find(".pid").attr("id");


                vat_rate = {{ $vat_rate }}; // per row: a non-taxable row must not leave the rows after it without VAT
                if($('#invoicetax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                      vat_rate = 0;
                }

                var vat = (tbody.find(".psubtotal").val().replace(/,/g,'') - stoneValue(tbody)) * (vat_rate/100); // never on the stones
                var total =  Number(tbody.find(".psubtotal").val().replace(/,/g,'')) + Number(vat);

                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotal').set(total);



            });

          });
          // stones (App\Support\Stones): stone weight × stone rate (per gram, base currency) ÷ the exchange rate, never taxed
          function stoneValue(tbody) {
            var exchangerate = window.ejNum($('#exchangeratecreateinvoice').val()) || 1;
            return Number((window.ejNum(tbody.find('.pstoneweight').val()) * window.ejNum(tbody.find('.pstonerate').val()) / exchangerate).toFixed(amount_accuracy));
          }

          // a stone change re-prices its line: the stone value comes off the taxable subtotal and the making
          $(document).on('change', '.pstoneweight,.pstonerate', function(){
            $(this).closest('tbody').find('.psubtotal').trigger('change');
          });

          $(document).on('change keyup','.pstoneweight,.pstonerate,.psubtotal,.ptotal,.pgweight,.ppurity,#metalgrate,#metalozrate,#metalexchangerate,#exchangeratecreateinvoice', function(){

                  var grams_per_ounce_rate = {{ $grams_per_ounce_rate }};
                  // Rate (Ounce) <-> Rate (g) use the plain 31.1035 with the exchange rate (TransactionMath::ozToG /
                  // gToOz): with grams_per_ounce_rate the gram rate came out $/AED times too big.
                  var grams_per_ounce = {{ (float) $grams_per_ounce }};



                  if( $(this).attr("id") == "metalgrate" ){

                      var metalozrate = ( $(this).val().replace(/,/g,'') * grams_per_ounce )   /  $('#metalexchangerate').val().replace(/,/g,'');
                      AutoNumeric.getAutoNumericElement('#metalozrate').set(metalozrate);

                      }else if( $(this).attr("id") == "metalozrate"){
                      var metalgrate = ( $(this).val().replace(/,/g,'') / grams_per_ounce )   * $('#metalexchangerate').val().replace(/,/g,'');
                      AutoNumeric.getAutoNumericElement('#metalgrate').set(metalgrate);
                    }


                    $(".tablemain").find('tbody').each(function () {



                        var tbody = $(this);

                        var rowcount  = tbody.find(".pid").attr("id");


                        // the line prices at its karat's navbar rate when one is set (MetalRates),
                        // otherwise at this page's own pure-weight formula, unchanged
                        var metalvalue = window.ejKaratValue(tbody, ( ( tbody.find(".ppweight").val().replace(/,/g,'') / grams_per_ounce_rate ) * ( $('#metalozrate').val().replace(/,/g,'') ) ) / $('#exchangeratecreateinvoice').val().replace(/,/g,''), $('#exchangeratecreateinvoice').val());

                        var stonevalue = stoneValue(tbody);

                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pstonevalue').set(stonevalue);

                        var totalmaking = Number(tbody.find(".psubtotal").val().replace(/,/g,'')) - Number(metalvalue) - stonevalue;
                        // the making per NET gram: total making ÷ (gross − stones), like WinGold (App\Support\Stones)
                        var netweight = Math.max(0, window.ejNum(tbody.find(".pgweight").val()) - window.ejNum(tbody.find(".pstoneweight").val()));
                        var unitmaking = netweight > 0 ? totalmaking / netweight : 0;

                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(unitmaking);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(totalmaking);


                      });

          });

          $(document).on('click','.btnremove', function(){

                $(this).closest('tbody').remove();

          })


          function totalcalc() {
                      // Hedge (Unfix or Fix): each line's VAT on its making only, as the server stores it (layouts/app.blade.php)
                      window.ejHedgeMakingVat('invoicetax', {{ (float) $vat_rate }}, {{ (int) cfg('amount_accuracy') }});


                      var tqty = 0;

                      $(".pqty").each(function () {
                          tqty = Number(tqty) + Number($(this).val().replace(/,/g,''));
                      });

                      var tgweight = 0;

                      $(".pgweight").each(function () {
                        tgweight = Number(tgweight) + Number($(this).val().replace(/,/g,''));
                        });

                      var tpweight = 0;

                      $(".ppweight").each(function () {
                        tpweight = Number(tpweight) + Number($(this).val().replace(/,/g,''));
                        });


                     var tsubtotalmaking = 0;

                      $(".ptotalmaking").each(function () {
                        tsubtotalmaking =  Number(tsubtotalmaking) + Number($(this).val().replace(/,/g,''));
                        });

                      var tsubtotal = 0;

                      $(".psubtotal").each(function () {
                        tsubtotal =  Number(tsubtotal) + Number($(this).val().replace(/,/g,''));
                        });

                      var tvat = 0;

                      $(".pvat").each(function () {
                        tvat = Number(tvat) + Number($(this).val().replace(/,/g,''));
                        });

                      var ttotal = 0;

                      $(".ptotal").each(function () {
                        ttotal = Number(ttotal) + Number($(this).val().replace(/,/g,''));
                        });

                        ttotal = Number(ttotal) - Number ( $('#roundingamount').val().replace(/,/g,'') )


                        var ttotalpayment = 0;
                        $(".paymentamount").each(function () {
                        ttotalpayment = Number(ttotalpayment) + Number($(this).val().replace(/,/g,''));
                        });

                        ttotalpayment = Number(ttotalpayment) + Number($("#credit").val().replace(/,/g,''));


                        AutoNumeric.getAutoNumericElement('#totalquantityshow').set(tqty);
                        AutoNumeric.getAutoNumericElement('#totalgweightshow').set(tgweight);
                        AutoNumeric.getAutoNumericElement('#totalpweightshow').set(tpweight);

                        // stones (App\Support\Stones)
                        var tstoneweight = 0, tstonevalue = 0;
                        $(".pstoneweight").each(function () { tstoneweight = Number(tstoneweight) + window.ejNum($(this).val()); });
                        $(".pstonevalue").each(function () { tstonevalue = Number(tstonevalue) + window.ejNum($(this).val()); });
                        AutoNumeric.getAutoNumericElement('#totalstoneweightshow').set(tstoneweight);
                        AutoNumeric.getAutoNumericElement('#totalstonevalueshow').set(tstonevalue);

                        AutoNumeric.getAutoNumericElement('#subtotalamountshow').set(tsubtotal);
                        AutoNumeric.getAutoNumericElement('#vatamountshow').set(tvat);
                        AutoNumeric.getAutoNumericElement('#totalamountshow').set(ttotal);

                        AutoNumeric.getAutoNumericElement('#totalpaymentshow').set(ttotalpayment);


                        setTimeout(totalcalc, 500);

            }

      totalcalc();

            function validatebutton(){
              if($('#table>tbody').length <= 0){
                  $('#savecreateinvoice').attr("disabled","disabled");
              }else{
                if(role == 2){
                  if(Number($('#totalpaymentshow').val().replace(/,/g,'')) == Number($('#totalamountshow').val().replace(/,/g,''))){
                    $('#savecreateinvoice').attr("disabled",false);
                  }else{
                    $('#savecreateinvoice').attr("disabled","disabled");
                  }
                }else{
                  $('#savecreateinvoice').attr("disabled",false);
                }
              }
              setTimeout(validatebutton, 500);
            }

      validatebutton();



      var goldrate = {{ fetchgoldrate() }};
      if (goldrate != 0){
        AutoNumeric.getAutoNumericElement('#metalozrate').set(goldrate);
        $('#metalozrate').change();

      }

      $('.btnadd').click();

      if(barcode != ""){
            $('.pid1').data('selectize').setValue(barcode);
        }
      $('.btnaddpayment').click();

      $(document).on('change keyup', '.paymentmethod', function(){

        if(branch == 1){
        if($(this).val() == 1){
          $(this).parent().parent().find('.paymentbank').data('selectize').setValue(10);

        }else{
          $(this).parent().parent().find('.paymentbank').data('selectize').setValue(11);

        }
      }


      })




});
</script>
@endpush
