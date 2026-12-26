{{-- Port of editbill.php --}}
@extends('layouts.app')
{{-- the '*' view composer overwrites $branch with the session branch; restore the bill's branch --}}
@php($branch = $pagebranch)

{{-- The legacy <form> wrapped both modals/modalentersubdetails.php (its submit button #saveeditbill) and the
     content-wrapper; the layout renders @stack('modals') right before @yield('content'), so the form opens here
     and is closed at the end of the content section. --}}
@push('modals')
<form type="action" method="post" action="{{ url('/editbill?id='.$id) }}">
  <x-edit-guard doc="bill" />
@csrf
@include('modals.modalentersubdetails')
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Purchases</h1>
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
          <div class="col-md-2">
            <h3 class="card-title">Edit Bill</h3>
          </div>


          <div class="col-md-2">
            <select class="form-control" name="billtype" id="billtype" style="float:right;margin-left:1%" required>
                  <option value="" disabled selected>Select Type</option>
                  <option value="1" >Unfix</option>
                  <option value="2" >Fix</option>
              </select>
          </div>

          <div class="col-md-2">
                <select class="form-control" name="billhedgetype" id="billhedgetype" style="width:100%;float:right;margin-left:1%" required>
                      <option value="" disabled  selected>Select Type</option>
                      <option value="1" >Hedge</option>
                      <option value="2">W/O Hedge</option>
                  </select>

            </div>

          <div class="col-md-2">
              <select class="form-control" name="billtax" id="billtax"  style="float:right"  required>
                      <option value="" disabled selected>Select Taxation</option>
                      <option value="1" >Tax</option>
                      <option value="2" >Tax-Free</option>
              </select>
          </div>
          <div class="col-md-2">

                <select class="form-control" name="billpurchaser" id="billpurchaser"  style="width:100%;float:right"  required>
                          <option value="" disabled selected>Select Purchaser</option>
                          {!! fetchselectuser($sessionbranch) !!}
                  </select>

        </div>


          <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnameeditbill">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" name="editbillbranch" value="{{ $branch }}"/>
            @include('partials.document-metal-badge', ['metalLabel' => $billmetallabel, 'metalChangeable' => false])
          </div>







          </div>
        </div>
        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Bill #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="billnumber" id="billnumber"    autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
          <label>Bill Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="billrefnumber" id="billrefnumber"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          @include('partials.bill-import-fields', ['bill' => $roweditbill])


          <div class="col-md-2">
          </div>






          <div class="col-md-2" style="visibility:hidden">

              <label>Rate (g)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" @unless (\App\Support\BillMetalRate::applies($billmetal ?? null)) required @endunless>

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

          <div class="col-md-2" >

@include('partials.bill-metal-rate', ['billmetal' => $billmetal ?? null, 'billmetalrate' => $billmetalrate ?? null])
{{-- a bill of a metal other than Gold: Rate (Ounce) stays, hidden, posting what it always did (App\Support\BillMetalRate) --}}
<div @if (\App\Support\BillMetalRate::applies($billmetal ?? null)) style="display:none" @endif>
<label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" @unless (\App\Support\BillMetalRate::applies($billmetal ?? null)) required @endunless>

        <div class="input-group-append">
          <span class="input-group-text"><b>$</b></span>
        </div>
      </div>
</div>
@if (\App\Support\NoGoldValue::stored($roweditbill))
{{-- saved with "Don't use gold value": this page cannot switch it off, but prices the lines without the gold value --}}
@include('partials.no-gold-value', ['noGoldValueChecked' => true, 'noGoldValueReadonly' => true])
@endif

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

            <div class="col-md-3">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" >
                  <select  class="form-control party" name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
            </div>

            <div class="col-md-3">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input  class="form-control" name="currencyabb" id="currencyabb" value="{{ fetchcurrencyabb($roweditbill->currency) }}" required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency" value="{{ $roweditbill->currency }}">
          </div>
            </div>
            <div class="col-md-3">
            <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control autonumericexchangerate" name="exchangerateeditbill" id="exchangerateeditbill" value="{{ $roweditbill->exchangerate }}"  type="text" autocomplete="off" value="1"   required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
            </div>






        </div>


        <br>
        <br>
        <table id="table" class="table table-bordered tablemain" >
          <thead>
            <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Stone Wt</th>
            <th>Pure Weight</th>
            <th>Subtotal Making</th>
            <th>Subtotal</th>
            <th>VAT</th>
            <th>Total</th>

            <th>
                <a  class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
            </th>
          </thead>

        </table>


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
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditbill->currency) }}</b></span>
                  </div>
          </div>
          </div>



          <div class="col-md-3">
          <label>Subtotal </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="subtotalamountshow" id="subtotalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditbill->currency) }}</b></span>
                  </div>
          </div>
          <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="vatamountshow" id="vatamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditbill->currency) }}</b></span>
                  </div>
          </div>

          <label>Rounding</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="roundingamount" id="roundingamount"   autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditbill->currency) }}</b></span>
                  </div>
          </div>


          <label>Total </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalamountshow" id="totalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditbill->currency) }}</b></span>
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
                    </div>
        <div class="col-md-3">
          <label>Total Payment</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalpaymentshow" id="totalpaymentshow"     autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditbill->currency) }}</b></span>
                  </div>
          </div>
          </div>


                    </br>
                    </br>
                    </br>


        </div>
        {{-- supplier credit (App\Support\SupplierCredit): part of the bill settled from the supplier's credit --}}
        @include('partials.supplier-credit', ['creditBill' => (int) $id, 'creditValue' => (float) ($roweditbill->supplier_credit ?? 0)])

        <!-- /.card-body -->

        {{-- the customer message of this document's hedge voucher (only while Hedge is chosen) --}}
        <div class="px-3">@include('partials.hedge-voucher-message', ['hedge' => '#billhedgetype', 'stored' => $roweditbill->print_message ?? null])</div>

        <div class="card-footer">
        <button type="button" class="btn btn-success btn-flat" id="nextopenentersubdetails" name="nextopenentersubdetails" style="float:right">Next</button>
        {{-- FTA plan R1.1: change the tax code of a line, with a reason --}}
        @include('partials.line-tax-codes', ['kind' => 'bill', 'taxField' => 'billtax', 'overrides' => \App\Support\TaxCodeOverride::existing('bill', (int) request()->query('id'))])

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
{{-- the Item Details pop-up of a line (like WinGold), outside the page's <form> --}}
@include('partials.item-details-modal', ['taxField' => 'billtax', 'exchangeField' => 'exchangerateeditbill', 'makingInBase' => false, 'purityDifference' => true])
<script>
$(document).ready (function (){

  var role  = 1;



    $('#nextopenentersubdetails').on('click', function() {

        var barcodeablecount = 0;

         $('.pbarcodeable').each(function () {
            if ($(this).val() == 1){
                barcodeablecount++;
            }
        });


        if(barcodeablecount > 0){
            $('#entersubdetailsmodal').modal({
            backdrop: 'static',
            keyboard: false
            });
        }else{
            $("#saveeditbill").click();
        }


  });


  $(".party").selectize();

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
            AutoNumeric.getAutoNumericElement('#exchangerateeditbill').set(data[5]);
            $("#exchangerateeditbill").change();

          },dataType:"json"

    })




});

  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })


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
            html+='<td><select class="form-control paymentmethod'+countpayment+'" name="paymentmethod[]" required><option value="" disabled selected>Select Method</option> <option value="1">Cash</option><option value="2">Credit/Debit Card</option><option value="3">Zelle</option><option value="4">Cheque</option><option value="5">Bank Wire</option> </select></td>';
            html+='<td><select class="form-control paymentbank'+countpayment+'" name="paymentbank[]" required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount($branch, 1) !!}</select></td>';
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
            html+='<td><select class="form-control pid pid'+count+' " name="item_id[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! fetchselectitems($branch, $billmetal) !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc pdesc'+count+'  " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required ><small class="text-muted d-block ppurityhint"></small>'
              +'<input type="hidden" class="pstandardpurity"></td>';   // the item's standard purity (App\Support\PurityDifference), shown only: the server reads the item
            html+='<td><input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            // stones (App\Support\Stones): Stone Wt comes off the gross weight (the pure weight is the net × purity); the Stone Rate per
            // gram (base currency) and the Stone Value (weight × rate ÷ exchange rate, apart from the metal and the making, never taxed)
            // are typed / shown in the Item Details pop-up (partials/item-details-modal): hidden inputs here, posted as before
            html+='<td><input type="text" class="form-control pstoneweight autonumericweightrow'+count+'" name="productstoneweight[]" autocomplete="off" placeholder="Stone Wt"><small class="text-muted pnetweight"></small><small class="text-muted d-block pstonevaluehint"></small>'
              +'<input type="text" class="form-control pstonerate autonumericamountrow'+count+'" name="productstonerate[]" autocomplete="off" tabindex="-1" style="display:none">'
              +'<input type="text" class="form-control pstonevalue autonumericamountrow'+count+'" name="productstonevalue[]" autocomplete="off" tabindex="-1" readonly style="display:none"></td>';
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"  required style="display:none"> <input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Subtotal Making"   required readonly></td>';
            html+='<td><input type="text"   class="form-control psubtotal autonumericamountrow'+count+'" name="productsubtotal[]" autocomplete="off" placeholder="Subtotal"  ></td>';
            html+='<td><input type="text"   class="form-control pvat autonumericamountrow'+count+'" name="productvat[]" autocomplete="off" placeholder="VAT"   readonly></td>';
            html+='<td><input type="text"   class="form-control ptotal autonumericamountrow'+count+'" name="producttotal[]" autocomplete="off" placeholder="Total"  ></td>';
            html+='<td><a class="btn btn-info btn-sm ej-item-details-open mb-1" role="button" title="Item Details" style="width:100%"><i class="fas fa-gem"></i></a><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" name="producttaxable"   class="ptaxable ptaxable'+count+'"><input style="display:none" class="pmetaltype pmetaltype'+count+'"><input style="display:none"   class="pbarcodeable pbarcodeable'+count+'" name="productbarcodeable[]"></td>';

            html+='</tr>';

            html+='</tbody>';

            $('#table').append(html);

            $('.pid'+count).selectize();

            AutoNumeric.multiple(".autonumericrow"+count,null, autonumeric);
            AutoNumeric.multiple(".autonumericweightrow"+count,null, autonumericweight);
            AutoNumeric.multiple(".autonumericamountrow"+count,null, autonumericamount);

            $(".pid").on('change' , function(e){




              var pid = $(this).val();
              var tbody=$(this).parent().parent().parent();
              var rowcount = tbody.find(".pid").attr("id");





              $('.pid'+rowcount).data('selectize').lock();

              var ptype = 7;

           $.ajax({


                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                            tbody.find('.pdesc').val(data['description']);
                            tbody.find('.pstandardpurity').val(data['standard_purity'] || 0);   // the stock is held at it, the supplier owed the line's own
                            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['actual_purity']);
                            tbody.find('.ppurity').trigger("change");
                            tbody.find('.ptaxable').val(data['taxable']);
                            tbody.find('.pmetaltype').val(data['metal_type_id'] || '');   // its metal (App\Support\Metal)
                            tbody.find('.pbarcodeable').val(data['barcodeable'])
                            if(data['barcodeable'] == 1){
                              AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({minimumValue: 1});
                            }else{
                              AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({minimumValue: 0});

                            }

                            window.ejItemDetails.autoOpen(tbody);   // the line's Item Details pop-up, like WinGold


                          }

               })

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
                if($('#billtax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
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
                    if($('#billtax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                            vat_rate = 0;
                    }

                    var subtotal =  (Number($(this).val().replace(/,/g,'')) + (vat_rate / 100) * stoneValue(tbody)) / ( 1+ (vat_rate / 100) ); // the stones untaxed
                    var vat = Number($(this).val().replace(/,/g,'')) -  Number(subtotal);

                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.psubtotal').set(subtotal);
                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);

                });


  });

          // stones (App\Support\Stones): stone weight × stone rate (per gram, base currency) ÷ the exchange rate, never taxed
          function stoneValue(tbody) {
            var exchangerate = window.ejNum($('#exchangerateeditbill').val()) || 1;
            return Number((window.ejNum(tbody.find('.pstoneweight').val()) * window.ejNum(tbody.find('.pstonerate').val()) / exchangerate).toFixed(amount_accuracy));
          }

          // a stone change re-prices its line: the stone value comes off the taxable subtotal and the making
          $(document).on('change', '.pstoneweight,.pstonerate', function(){
            $(this).closest('tbody').find('.psubtotal').trigger('change');
          });

          $(document).on('change keyup','.pstoneweight,.pstonerate,.psubtotal,.ptotal,.pgweight,.ppurity,#metalgrate,#metalozrate,#metalexchangerate,#billtax,#currency,#exchangerateeditbill', function(){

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

                    var rowcount  = tbody.find(".pid").attr("id");

                    // a non-gold line is priced by its own metal's rate (window.ejMetalValue)
                    var metalvalue = window.ejNoGoldValue() ? 0 : window.ejMetalValue(tbody, ( tbody.find(".ppweight").val().replace(/,/g,'') / grams_per_ounce_rate ) * ( $('#metalozrate').val().replace(/,/g,'')  ));

                    var stonevalue = stoneValue(tbody);
                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pstonevalue').set(stonevalue);
                    var totalmaking = Number(tbody.find(".psubtotal").val().replace(/,/g,'')) - Number(metalvalue) - stonevalue;
                    // the making per GROSS gram: the grams of the stones carry making too (App\Support\Stones)
                    var grossweight = window.ejNum(tbody.find(".pgweight").val());
                    var unitmaking = grossweight > 0 ? totalmaking / grossweight : 0;

                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(unitmaking);
                    AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(totalmaking);



                      });

          });

          $(document).on('click','.btnremove', function(){

                $(this).closest('tbody').remove();

          })


          function totalcalc() {
                      // Hedge (Unfix or Fix): each line's VAT on its making only, as the server stores it (layouts/app.blade.php)
                      window.ejHedgeMakingVat('billtax', {{ (float) $vat_rate }}, {{ (int) cfg('amount_accuracy') }});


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

                        ttotal = Number(ttotal) - Number ( $('#roundingamount').val().replace(/,/g,'') )

                        var ttotalpayment = 0;
                        $(".paymentamount").each(function () {
                        ttotalpayment = Number(ttotalpayment) + Number($(this).val().replace(/,/g,''));
                        });



                        AutoNumeric.getAutoNumericElement('#totalquantityshow').set(tqty);
                        AutoNumeric.getAutoNumericElement('#totalgweightshow').set(tgweight);
                        AutoNumeric.getAutoNumericElement('#totalpweightshow').set(tpweight);
                        var tstoneweight = 0, tstonevalue = 0;
                        $('.pstoneweight').each(function () { tstoneweight += window.ejNum($(this).val()); });
                        $('.pstonevalue').each(function () { tstonevalue += window.ejNum($(this).val()); });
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
                  $('#nextopenentersubdetails').attr("disabled","disabled");
              }else{
                if(role == 2){
                  if(Number((Number($('#totalpaymentshow').val().replace(/,/g,'')) + supplierCreditAmount()).toFixed({{ (int) cfg('amount_accuracy') }})) == Number($('#totalamountshow').val().replace(/,/g,''))){
                    $('#nextopenentersubdetails').attr("disabled",false);
                  }else{
                    $('#nextopenentersubdetails').attr("disabled","disabled");
                  }
                }else{
                  $('#nextopenentersubdetails').attr("disabled",false);
                }
              }
              setTimeout(validatebutton, 500);
            }

      validatebutton();



      $('#billnumber').val({{ $roweditbill->id }});
      $('#billrefnumber').val("{{ $roweditbill->billrefnumber }}");

     $('#billtype').val({{ (int) $roweditbill->billtype }} );
     $('#billhedgetype').val({{ (int) $roweditbill->billhedgetype }} );
     $('#billtax').val({{ (int) $roweditbill->billtax }} );
     $('#billpurchaser').val({{ (int) $roweditbill->purchaser }} );


     AutoNumeric.getAutoNumericElement('#metalozrate').set({{ (float) $roweditbill->metalozrate }} );
    AutoNumeric.getAutoNumericElement('#metalgrate').set({{ (float) $roweditbill->metalgrate }} );
    AutoNumeric.getAutoNumericElement('#metalexchangerate').set({{ (float) $roweditbill->metalexchangerate }} );

    $('#date').val("{{ date('d/m/Y', strtotime($roweditbill->date)) }} ");
    $('.party').data('selectize').setValue({{ (int) $roweditbill->party }},1);

    AutoNumeric.getAutoNumericElement('#roundingamount').set({{ (float) $roweditbill->roundoff }} );


    // each barcode's stored stone weight, for the pieces modal (App\Support\BillStones)
    window.ejPieceStones = {!! json_encode($piecestones ?? [], JSON_FORCE_OBJECT) !!};
    var editcount = 0;
@foreach ($editbilldetails as $d)
@php($roweditbilldetails = $d['row'])
@php($rowitembarcodeable = $d['item'])
                $('.btnadd').click();
                editcount++;
                $('.pmetaltype'+editcount).val('{{ \App\Support\Metal::ofItem($roweditbilldetails->item_id) }}'); // its metal (App\Support\Metal)

                $('.pid'+editcount).data('selectize').setValue("{{ $roweditbilldetails->item_id }}" ,1);
                $('.pid'+editcount).closest('tbody').find('.pstandardpurity').val({{ (float) ($standardpurities[$roweditbilldetails->item_id] ?? 0) }});
                $('.pdesc'+editcount).val("{{ $roweditbilldetails->description }}");
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppurity').set({{ (float) $roweditbilldetails->purity }});
                AutoNumeric.getAutoNumericElement('.autonumericrow'+editcount+'.pqty').set({{ (float) $roweditbilldetails->quantity }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.pgweight').set({{ (float) $roweditbilldetails->gweight }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppweight').set({{ (float) $roweditbilldetails->pweight }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.pstoneweight').set({{ (float) ($roweditbilldetails->stone_weight ?? 0) }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.pstonerate').set({{ (float) ($roweditbilldetails->stone_rate ?? 0) }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.pstonevalue').set({{ (float) ($roweditbilldetails->stone_value ?? 0) }});





                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.punitmaking').set({{ (float) $roweditbilldetails->unitmaking }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.ptotalmaking').set({{ (float) $roweditbilldetails->totalmaking }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.psubtotal').set({{ (float) $roweditbilldetails->subtotal }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.pvat').set({{ (float) $roweditbilldetails->vat }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.ptotal').set({{ (float) $roweditbilldetails->total }});

                $('.pbarcodeable'+editcount).val({{ (int) ($rowitembarcodeable->barcodeable ?? 0) }});
                $('.ptaxable'+editcount).val({{ (int) ($rowitembarcodeable->taxable ?? 0) }});

                $('.pid'+editcount).data('selectize').lock();


@endforeach

var editcountpayment = 0;
@foreach ($editpaymentdetails as $roweditpaymentdetails)
                $('.btnaddpayment').click();
                editcountpayment++;


                AutoNumeric.getAutoNumericElement('.autonumericamountrowpayment'+editcountpayment+'.paymentamount').set({{ (float) $roweditpaymentdetails->amount }});
                $('.paymentmethod'+editcountpayment).data('selectize').setValue("{{ $roweditpaymentdetails->method }}" ,1);
                $('.paymentbank'+editcountpayment).data('selectize').setValue("{{ $roweditpaymentdetails->bank_account }}" ,1);



@endforeach





});
</script>
@endpush
