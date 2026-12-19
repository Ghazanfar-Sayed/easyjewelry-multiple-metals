{{-- Port of createinvoicewholesale.php --}}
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
<form type="action" method="post" action="{{ url('/createinvoicewholesale?branch='.$pagebranch) }}" >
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

              <h3 class="card-title">Create Invoice Wholesale</h3>


            </div>

            <div class="col-md-2">

              <select class="form-control" name="invoiceterm" id="invoiceterm" style="width:100%;float:right;margin-left:1%;display:none" required>
                  <option value="" disabled>Select Term</option>
                  <option value="1" selected>Cash</option>
                  <option value="2">3 Days</option>
                  <option value="3">7 Days</option>
                  <option value="4">15 Days</option>
                  <option value="5">21 Days</option>
                  <option value="6">30 Days</option>
              </select>

            </div>

            <div class="col-md-2">
                <select class="form-control" name="invoicetype" id="invoicetype" style="width:100%;float:right;margin-left:1%" required>
                      <option value="" disabled >Select Type</option>
                      <option value="1" >Unfix</option>
                      <option value="2" selected>Fix</option>
                  </select>

            </div>

            <div class="col-md-2">
                <select class="form-control" name="invoicehedgetype" id="invoicehedgetype" style="width:100%;float:right;margin-left:1%" required>
                      <option value="" disabled >Select Type</option>
                      <option value="1" selected>Hedge</option>
                      <option value="2">W/O Hedge</option>
                  </select>

            </div>

            <div class="col-md-2">

            <select class="form-control" name="invoicetax" id="invoicetax"  style="width:100%;float:right;margin-left:1%"  required>
                      <option value="" disabled>Select Taxation</option>
                      <option value="1">Tax</option>
                      <option value="2" >Tax-Free</option>
            </select>


            </div>


            <div class="col-md-2">

            <select class="form-control" name="invoicesalesman" id="invoicesalesman"  style="width:100%;float:right"  required>
                      <option value="" disabled selected>Select Salesman</option>
                      {!! fetchselectsalesman($sessionbranch, defaultsalesman($sessionbranch)) !!}
              </select>

            </div>

            <div class="col-md-1">
              <h3 class="card-title" style="float:right"><b><span class="branchnamecreateinvoice">{{ fetchbranchname($pagebranch) }}</span></b></h3>
              <input style="display:none" name="createinvoicebranch" value="{{ $pagebranch }}"/>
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
                      <input type="number" class="form-control" name="invoicenumber" id="invoicenumber"  value="@if ($pagebranch == 1){{ $rowinvoiceid->branch_1 ?? '' }}@elseif ($pagebranch == 2){{ $rowinvoiceid->branch_2 ?? '' }}@elseif ($pagebranch == 3){{ $rowinvoiceid->branch_3 ?? '' }}@elseif ($pagebranch == 4){{ $rowinvoiceid->branch_4 ?? '' }}@endif" autocomplete="off" readonly>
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
        <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>

        <div class="input-group-append">
          <span class="input-group-text"><b>$</b></span>
          @include('partials.karat-link')
        </div>
      </div>
      @include('partials.no-gold-value')
</div>

</div>

          </div>


        <br>

        <div class="row">

        <div class="col-md-3">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          {{-- FTA plan R1.3: the date of supply --}}
          @include('partials.supply-date', ['supplyDate' => null, 'col' => 'col-md-3'])
          {{-- E-invoicing W0: the payment due date (blank = date + payment terms) --}}
          @include('partials.due-date', ['dueDate' => null, 'col' => 'col-md-3'])

            <div class="col-md-3">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control party"  name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($pagebranch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>
            </div>

            <div class="col-md-3">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency">
          </div>
            </div>


            <div class="col-md-3">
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
        <div style="overflow:auto">
        <table id="table" class="table table-bordered tablemain">
          <thead>
            <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Gross Weight</th>
            <th>Stone Wt</th>
            <th>Pure Weight</th>
            <th>Unit Making</th>
            <th>Subtotal Making</th>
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
                    <span class="input-group-text currency_abbchange"><b>AED</b></span>
                  </div>
          </div>
          <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="vatamountshow" id="vatamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>AED</b></span>
                  </div>
          </div>

          <label>Rounding</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="roundingamount" id="roundingamount"   autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>AED</b></span>
                  </div>
          </div>


          <label>Total </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalamountshow" id="totalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>AED</b></span>
                  </div>
          </div>
          </div>
        </div>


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
@include('modals.modalchoosebranchmetal', ['wizardUrl' => url('/createinvoicewholesale'), 'wizardBranch' => $pagebranch, 'wizardMetalNeeded' => $invoicemetalneeded])
@endsection

@push('scripts')
{{-- the Item Details pop-up of a line (like WinGold), outside the page's <form> --}}
@include('partials.item-details-modal', ['taxField' => 'invoicetax', 'exchangeField' => 'exchangeratecreateinvoice', 'makingInBase' => true])
@include('partials.document-metal-lines-js', ['lineMetal' => $invoicemetal, 'lineDocument' => 'invoice'])
@include('partials.pull-from-branch-js')
<script>
$(document).ready (function (){

  var branch = {{ $pagebranch != null ? $pagebranch : 0 }};

  // no branch yet, or its metal still to be chosen: modals/modalchoosebranchmetal opens by itself (Branch, then Metal type)



  $('#invoicetax').val({{ $pagebranch }})

  if(branch == 1){
      $('#invoicetype').val(2)

    }else if(branch == 2){
      $('#invoicetype').val(1)
    }

  $('#invoicehedgetype').val({{ $pagebranch }})


  $(".party").selectize();

  // lines of another branch's barcodes: asked on save, transferred with the invoice
  ejPullFromBranch.guard($('#savecreateinvoice').closest('form').get(0), @json((string) fetchbranchname($pagebranch)));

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



                            $('#currency').val(data[3]);
                            $('#currencyabb').val(data[4]);
                            $(".currency_abbchange").html("<b>"+data[4]+"</b>");
                            AutoNumeric.getAutoNumericElement('#exchangeratecreateinvoice').set(data[5]);
                            $("#exchangeratecreateinvoice").change();

                          },dataType:"json"

                    })




   });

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

  var count  = 0
  $(document).on('click','.btnadd', function(){

            count ++;

            var html='';
            html+='<tbody>';

            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select class="form-control pid pid'+count+' " name="productdetailsid[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! getavailableitems($pagebranch, 0, $invoicemetal) !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required >';
            html+='<input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity" min="0" value="0" style="display:none"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            // stones (App\Support\Stones): Stone Wt comes off the gross weight (the pure weight is the net × purity); the Stone Rate per
            // gram (base currency) and the Stone Value (weight × rate ÷ exchange rate, apart from the metal and the making, never taxed)
            // are typed / shown in the Item Details pop-up (partials/item-details-modal): hidden inputs here, posted as before
            html+='<td><input type="text" class="form-control pstoneweight autonumericweightrow'+count+'" name="productstoneweight[]" autocomplete="off" placeholder="Stone Wt"><small class="text-muted pnetweight"></small><small class="text-muted d-block pstonevaluehint"></small>'
              +'<input type="text" class="form-control pstonerate autonumericamountrow'+count+'" name="productstonerate[]" autocomplete="off" tabindex="-1" style="display:none">'
              +'<input type="text" class="form-control pstonevalue autonumericamountrow'+count+'" name="productstonevalue[]" autocomplete="off" tabindex="-1" readonly style="display:none"></td>';
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td ><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"  required > </td>';
            html+='<td ><input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Subtotal Making"   required ></td>';
            html+='<td ><input type="text"   class="form-control psubtotal autonumericamountrow'+count+'" name="productsubtotal[]" autocomplete="off" placeholder="Subtotal"  readonly></td>';
            html+='<td ><input type="text"   class="form-control pvat autonumericamountrow'+count+'" name="productvat[]" autocomplete="off" placeholder="VAT"   readonly></td>';
            html+='<td ><input type="text"   class="form-control ptotal autonumericamountrow'+count+'" name="producttotal[]" autocomplete="off" placeholder="Total"  readonly></td>';
            html+='<td><a class="btn btn-info btn-sm ej-item-details-open mb-1" role="button" title="Item Details" style="width:100%"><i class="fas fa-gem"></i></a><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" name="producttaxable[]" class="ptaxable"><input style="display:none"  class="pidreal" name="item_id[]"/><input style="display:none" class="pbarcodeable" name="productbarcodeable[]"><input style="display:none" class="pkarat"><input style="display:none" class="pmetaltype"></td>';

            html+='</tr>';

            html+='</tbody>';

            $('#table').append(html);



            $('.pid'+count).selectize({ onType: ejPullFromBranch.onType(branch), onChange: ejPullFromBranch.onChange() });

            AutoNumeric.multiple(".autonumericrow"+count,null, autonumeric);
            AutoNumeric.multiple(".autonumericweightrow"+count,null, autonumericweight);
            AutoNumeric.multiple(".autonumericamountrow"+count,null, autonumericamount);

            $(".pid").on('change' , function(e){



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

              var text = $(this).children("option:selected" ).text();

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
                $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype,metal:ejDocumentMetal.id},
                      success:function(data){
                        if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }   // App\Support\DocumentMetal: of another metal

                        tbody.find('.pdesc').val(data['description']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['purity']);
                        AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').set(1);
                        tbody.find('.pqty').attr("readonly",true);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(data['gweight']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(data['pweight']);
                        // the piece's stones (App\Support\Stones): its stone weight, and its stone cost per gram as the rate to start from
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pstoneweight').set(data['stone_weight'] || 0);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pstonerate').set(data['stone_rate'] || 0);
                        tbody.find('.pstoneweight').attr("readonly",true).attr("tabindex","-1");
                        tbody.find('.pstonerate').trigger('change');
                        tbody.find('.ptaxable').val(data['taxable']);
                        tbody.find('.pkarat').val(data['karat'] || '');   // karat rate of this line (navbar)
                        tbody.find('.pmetaltype').val(data['metal_type_id'] || '');   // its metal: only a Gold line takes a karat rate
                        tbody.find('.pidreal').val(data['item_id']);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(data['unitmaking']);
                        tbody.find('.pbarcodeable').val(1);



                      }

                  })
              }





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

             $(".pgweight,.pstoneweight,.punitmaking").on('change keyup' , function(e){

                  var tbody = $(this).parent().parent().parent();
                  var rowcount = tbody.find(".pid").attr("id");

                  // the making per NET gram: unit making × (gross − stones), like WinGold (App\Support\Stones)
                      var val = window.ejNum(tbody.find('.punitmaking').val()) * Math.max(0, window.ejNum(tbody.find(".pgweight").val()) - window.ejNum(tbody.find(".pstoneweight").val()));

                  AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(val);

              });

              $(".ptotalmaking").on('change keyup' , function(e){

                  var tbody = $(this).parent().parent().parent();
                  var rowcount = tbody.find(".pid").attr("id");

                  var netweight = Math.max(0, window.ejNum(tbody.find(".pgweight").val()) - window.ejNum(tbody.find(".pstoneweight").val()));   // per NET gram (gross − stones)
                      var val = netweight > 0 ? window.ejNum(tbody.find('.ptotalmaking').val()) / netweight : 0;

                  AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(val);

              });



  });



          $(document).on('change keyup','.pstoneweight,.pstonerate,.ptotalmaking,.punitmaking,.pgweight,.ppurity,#metalgrate,#metalozrate,#metalexchangerate,#invoicetax,#exchangeratecreateinvoice', function(){

                  var vat_rate = {{ $vat_rate }};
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
                        var rowcount = tbody.find(".pid").attr("id");



                        if($('#invoicetax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                          vat_rate = 0;
                        }
                        console.log(tbody.find('.ptotalmaking').val())
                        var totalmaking = tbody.find('.ptotalmaking').val().replace(/,/g,'');

                        // the line prices at its karat's navbar rate when one is set (MetalRates),
                        // otherwise at this page's own pure-weight formula, unchanged
                        // "Don't use gold value" (Unfix W/O Hedge): the making only
                        var metalvalue = window.ejNoGoldValue() ? 0 : window.ejKaratValue(tbody, ( tbody.find(".ppweight").val().replace(/,/g,'') / grams_per_ounce ) * ( $('#metalexchangerate').val().replace(/,/g,'') * $('#metalozrate').val().replace(/,/g,'')  ))


                        // stones (App\Support\Stones): stone weight × stone rate in the base currency, part of the subtotal, never taxed
                        var stonebase = Number((window.ejNum(tbody.find('.pstoneweight').val()) * window.ejNum(tbody.find('.pstonerate').val())).toFixed(amount_accuracy));
                        var exchangerate = window.ejNum($('#exchangeratecreateinvoice').val()) || 1;
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pstonevalue').set(stonebase / exchangerate);

                        var subtotal = (Number(totalmaking) + Number(metalvalue) + stonebase) / Number($('#exchangeratecreateinvoice').val().replace(/,/g,''));
                        var vat = (Number(totalmaking) / Number($('#exchangeratecreateinvoice').val().replace(/,/g,''))) * (vat_rate/100); // making in the document currency (FTA plan F4)
                        var total = subtotal + vat;


                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.psubtotal').set(subtotal);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotal').set(total);



                      });

          });

          $(document).on('click','.btnremove', function(){

                $(this).closest('tbody').remove();

          })


          function totalcalc() {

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

                        ttotal = Number(ttotal) + Number ( $('#roundingamount').val().replace(/,/g,'') )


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

                        setTimeout(totalcalc, 500);

            }

      totalcalc();

            function validatebutton(){
              if($('tbody').length <= 0){
                  $('#savecreateinvoice').attr("disabled","disabled");
              }else{
                $('#savecreateinvoice').attr("disabled",false);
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



});
</script>
@endpush
