{{-- Port of viewinvoice1.php --}}
@extends('layouts.app')
@php($branch = $pagebranch) {{-- the global view composer overrides $branch with the session branch; restore the invoice's branch --}}
{{-- Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals show only on an invoice with stones --}}
@php($hasStones = (float) ($roweditinvoice->totalstoneweight ?? 0) > 0 || collect($editinvoicedetails)->contains(fn ($d) => (float) ($d['details']->stone_weight ?? 0) > 0))

@section('content')
<form type="action" method="post"  action="{{ url('/viewinvoice1?id='.$id) }}" >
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
          <div class="col-sm-6 text-right">
            {{-- Port-era: the everyday print and the FTA tax-invoice print (partials/print-choice); a debit note has its own print --}}
            @if (! \App\Support\DebitNote::isDebitNote($roweditinvoice) && \App\Support\LegacyAccess::can('invoice.print'))
              @include('partials.print-choice', ['printUrl' => url('/invoice?id='.(int) $id), 'kind' => 'invoice',
                  'disabled' => (int) $roweditinvoice->invoicetax === 2 ? 'Tax-free invoices cannot be printed' : null, 'rcm' => $roweditinvoice])
            @endif
            {{-- E-invoicing register (B2): Draft / Due in N days / OVERDUE / Posted badge and the Post button --}}
            @include('partials.einvoice-status', ['type' => 'invoice', 'row' => $roweditinvoice])
            @include('partials.void-actions', ['onViewPage' => true, 'row' => $roweditinvoice, 'type' => 9, 'noun' => \App\Support\DebitNote::isDebitNote($roweditinvoice) ? 'debit note' : 'invoice'])
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">
      @include('partials.void-banner', ['kind' => 'invoice', 'id' => $roweditinvoice->id])

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
        <div class="row">

                <div class="col-md-2">

                  <h3 class="card-title">View Invoice</h3>

                </div>

                <div class="col-md-2">

                  <select class="form-control" name="invoiceterm" id="invoiceterm" style="width:100%;float:right;margin-left:1%" required>
                      <option value="" disabled selected>Select Term</option>
                      <option value="1">Cash</option>
                      <option value="2">3 Days</option>
                      <option value="2">7 Days</option>
                      <option value="2">15 Days</option>
                      <option value="2">21 Days</option>
                      <option value="2">30 Days</option>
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

                <select class="form-control" name="invoicetax" id="invoicetax"  style="width:100%;float:right;margin-left:1%"  required>
                          <option value="" disabled selected>Select Taxation</option>
                          <option value="1" >Tax</option>
                          <option value="2" >Tax-Free</option>
                </select>


                </div>


                <div class="col-md-2">

                <select class="form-control" name="invoicesalesman" id="invoicesalesman"  style="width:100%;float:right"  required>
                          <option value="" disabled>Select Salesman</option>
                          {!! fetchselectsalesman($sessionbranch, $roweditinvoice->salesman ?? null) !!}
                  </select>

                </div>

                <div class="col-md-2">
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
                      <input type="text" class="form-control" name="invoicenumber" id="invoicenumber"   autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
          </div>
          <div class="col-md-2">
          </div>

          <div class="col-md-2">

          @include('partials.invoice-metal-rate', ['invoicemetal' => $invoicemetal ?? null, 'invoicemetalrate' => $invoicemetalrate ?? null, 'metalRateReadonly' => true])
{{-- an invoice of a metal other than Gold: Rate (Ounce) stays, hidden, posting what it always did (App\Support\InvoiceMetalRate) --}}
<div @if (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) style="display:none" @endif>
<label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                  </div>
                </div>
</div>

          </div>

          <div class="col-md-2">

              {{-- an invoice of a metal other than Gold: Rate (g) stays, hidden, posting what it always did (App\Support\InvoiceMetalRate) --}}
<div @if (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) style="display:none" @endif>
<label>Rate (g)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" @unless (\App\Support\InvoiceMetalRate::applies($invoicemetal ?? null)) required @endunless>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>AED</b></span>
                  </div>
                </div>
</div>

        </div>




          <div class="col-md-2">
          <label>Exchanage Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate"  placeholder="Exchange Rate ($/AED)" value="{{ number_format((float) $usd_aed_rate, (int) $exchange_rate_accuracy) }}"  autocomplete="off" required>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$/AED</b></span>
                  </div>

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
          <div class="col-md-3">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control party"  name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
                  <button type="button" class="btn btn-primary .partybalancebutton"  data-toggle="modal" data-target="#partybalancemodal"><i class="fas fa-id-card-alt"></i></button>

          </div>
            </div>


            <div class="col-md-3">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="currencyabb" id="currencyabb" value="{{ fetchcurrencyabb($roweditinvoice->currency) }}"  required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency" value="{{ $roweditinvoice->currency }}">
          </div>
            </div>



            <div class="col-md-3">
            <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control autonumericexchangerate" name="exchangerateeditinvoice" id="exchangerateeditinvoice" type="text" autocomplete="off" value="{{ $roweditinvoice->exchangerate }}"   required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
            </div>






        </div>


        <br>
        <br>
        <table id="table" class="table table-bordered">
          <thead>
            <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            @if ($hasStones)
            <th>Stone Wt</th>
            @endif
            <th>Pure Weight</th>
            <th>Unit Making</th>
            <th>Subtotal Making</th>
            @if ($hasStones)
            <th>Stone Value</th>
            @endif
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
          <label>Total Quantity</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumeric" name="totalquantityshow" id="totalquantityshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>
          </div>

        <div class="col-md-3">
          <label>Total Gross Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshow" id="totalgweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>
          <div class="col-md-3">
          <label>Total Pure Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshow" id="totalpweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          @if ($hasStones)
          <label>Total Stone Wt</label>
                <div class="input-group">
                  <input type="text" class="form-control" id="totalstoneweightshow" value="{{ number_format((float) ($roweditinvoice->totalstoneweight ?? 0), (int) $weight_accuracy) }}" autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          <label>Total Stone Value</label>
                <div class="input-group">
                  <input type="text" class="form-control" id="totalstonevalueshow" value="{{ number_format((float) ($roweditinvoice->totalstonevalue ?? 0), (int) $amount_accuracy) }}" autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>
          @endif
          </div>



          <div class="col-md-3">
          <label>Subtotal </label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="subtotalamountshow" id="subtotalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>
          <label>VAT</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="vatamountshow" id="vatamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>

          <label>Rounding</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="roundingamount" id="roundingamount"   autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>


          <label>Total </label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalamountshow" id="totalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditinvoice->currency) }}</b></span>
                  </div>
          </div>
          </div>
        </div>


        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button  class="btn btn-danger btn-flat" style="float:left" onclick="window.history.go(-1); return false;">Back</button>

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
@include('partials.document-metal-lines-js', ['lineMetal' => $invoicemetal, 'lineDocument' => 'invoice'])
<script>
$(document).ready (function (){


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
            AutoNumeric.getAutoNumericElement('#exchangerateeditinvoice').set(data[5]);
            $('#exchangerateeditinvoice').change();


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




  var count  = 0
  $(document).on('click','.btnadd', function(){

            count ++;

            var html='';
            html+='<tbody>';

            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select class="form-control pid pid'+count+' " name="productdetailsid[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! $availableitems !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc pdesc'+count+' " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required ></td>';
            html+='<td><input type="text" class="form-control  pqty  pqty'+count+' autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity" min="0"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
@if ($hasStones)
            html+='<td><input type="text" class="form-control pstoneweight pstoneweight'+count+'" autocomplete="off" placeholder="Stone Wt" readonly></td>';
@endif
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td ><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"  required > </td>';
            html+='<td ><input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Subtotal Making"   required ></td>';
@if ($hasStones)
            html+='<td><input type="text" class="form-control pstonevalue pstonevalue'+count+'" autocomplete="off" placeholder="Stone Value" readonly></td>';
@endif
            html+='<td ><input type="text"   class="form-control psubtotal autonumericamountrow'+count+'" name="productsubtotal[]" autocomplete="off" placeholder="Subtotal"  readonly></td>';
            html+='<td ><input type="text"   class="form-control pvat autonumericamountrow'+count+'" name="productvat[]" autocomplete="off" placeholder="VAT"   readonly></td>';
            html+='<td ><input type="text"   class="form-control ptotal autonumericamountrow'+count+'" name="producttotal[]" autocomplete="off" placeholder="Total"  readonly></td>';
            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" class="ptaxable ptaxable'+count+'"><input style="display:none"  class="pidreal pidreal'+count+'" name="item_id[]"/><input style="display:none" class="pbarcodeable pbarcodeable'+count+'" name="productbarcodeable[]"></td>';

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
                        tbody.find('.pidreal').val(data['id']);
                        tbody.find('.pbarcodeable').val(2);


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
                        tbody.find('.ptaxable').val(data['taxable']);
                        tbody.find('.pidreal').val(data['item_id']);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(data['unitmaking']);
                        tbody.find('.pbarcodeable').val(1);

                      }

                  })
              }






             });

             $(".pgweight,.ppurity").on('change keyup' , function(e){


                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                var val = tbody.find('.pgweight').val().replace(/,/g,'') * tbody.find('.ppurity').val().replace(/,/g,'');

                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(val);

             });

             $(".pgweight,.punitmaking").on('change keyup' , function(e){

                  var tbody = $(this).parent().parent().parent();
                  var rowcount = tbody.find(".pid").attr("id");

                  var val = tbody.find('.punitmaking').val().replace(/,/g,'') * tbody.find('.pgweight').val().replace(/,/g,'') ;

                  AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(val);

              });

              $(".ptotalmaking").on('change keyup' , function(e){

                  var tbody = $(this).parent().parent().parent();
                  var rowcount = tbody.find(".pid").attr("id");

                  var val =  tbody.find('.ptotalmaking').val().replace(/,/g,'') / tbody.find('.pgweight').val().replace(/,/g,'');

                  AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(val);

              });



  });

  $(".ptotalmaking,.punitmaking,.pgweight,.ppurity,#metalgrate,#metalozrate,#metalexchangerate,#invoicetax,#exchangerateeditinvoice,.party").on('change keyup' , function(e){

                  var vat_rate = {{ (float) $vat_rate }};
                  var grams_per_ounce_rate = {{ (float) $grams_per_ounce_rate }};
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

                  $('#table').find('tbody').each(function () {   // the item rows only: a stray <tbody> (the Suggest Price modal, the payments table) has no .pid, and the row's AutoNumeric
                  // lookup then returns null and throws, aborting the whole recalculation


                        var tbody = $(this);
                        var rowcount = tbody.find(".pid").attr("id");



                        if($('#invoicetax').val() == 2 || tbody.find(".ptaxable").val() == 2){
                          vat_rate = 0;
                        }

                        var totalmaking = tbody.find('.ptotalmaking').val().replace(/,/g,'');
                        var metalvalue = ( tbody.find(".ppweight").val().replace(/,/g,'') / grams_per_ounce_rate ) * (  $('#metalozrate').val().replace(/,/g,'')  )


                        var subtotal = (Number(totalmaking) + Number(metalvalue)) / Number($('#exchangerateeditinvoice').val().replace(/,/g,''));
                        var vat = subtotal *  (vat_rate/100);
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

                        ttotal = Number(ttotal) - Number ( $('#roundingamount').val().replace(/,/g,'') )


                        AutoNumeric.getAutoNumericElement('#totalquantityshow').set(tqty);
                        AutoNumeric.getAutoNumericElement('#totalgweightshow').set(tgweight);
                        AutoNumeric.getAutoNumericElement('#totalpweightshow').set(tpweight);


                        AutoNumeric.getAutoNumericElement('#subtotalamountshow').set(tsubtotal);
                        AutoNumeric.getAutoNumericElement('#vatamountshow').set(tvat);
                        AutoNumeric.getAutoNumericElement('#totalamountshow').set(ttotal);

                        setTimeout(totalcalc, 500);

            }

      totalcalc();

            function validatebutton(){
              if($('tbody').length <= 0){
                  $('#saveeditinvoice').attr("disabled","disabled");
              }else{
                $('#saveeditinvoice').attr("disabled",false);
              }
              setTimeout(validatebutton, 500);
            }

      validatebutton();







  $('#invoicenumber').val({{ (int) $roweditinvoice->id }});

  $('#invoiceterm').val({{ (int) $roweditinvoice->invoiceterm }} );
  $('#invoicetype').val({{ (int) $roweditinvoice->invoicetype }} );
  $('#invoicetax').val({{ (int) $roweditinvoice->invoicetax }} );
  $('#invoicesalesman').val({{ (int) $roweditinvoice->salesman }} );

  AutoNumeric.getAutoNumericElement('#metalozrate').set({{ (float) $roweditinvoice->metalozrate }} );
  AutoNumeric.getAutoNumericElement('#metalgrate').set({{ (float) $roweditinvoice->metalgrate }} );
  AutoNumeric.getAutoNumericElement('#metalexchangerate').set({{ (float) $roweditinvoice->metalexchangerate }} );

  $('#date').val("{{ date('d/m/Y', strtotime((string) $roweditinvoice->date)) }} ");
  $('.party').data('selectize').setValue({{ (int) $roweditinvoice->party }},1);


  AutoNumeric.getAutoNumericElement('#roundingamount').set({{ (float) $roweditinvoice->roundoff }} );


    var editcount = 0;
  @foreach ($editinvoicedetails as $row)
                @php($roweditinvoicedetails = $row['details'])
                @php($rowitembarcodeable = $row['item'])

                $('.btnadd').click();
                editcount++;


                $('.pdesc'+editcount).val({!! json_encode((string) $roweditinvoicedetails->description) !!});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppurity').set({{ (float) $roweditinvoicedetails->purity }});
                AutoNumeric.getAutoNumericElement('.autonumericrow'+editcount+'.pqty').set({{ (float) $roweditinvoicedetails->quantity }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.pgweight').set({{ (float) $roweditinvoicedetails->gweight }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppweight').set({{ (float) $roweditinvoicedetails->pweight }});

                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.punitmaking').set({{ (float) $roweditinvoicedetails->unitmaking }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.ptotalmaking').set({{ (float) $roweditinvoicedetails->totalmaking }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.psubtotal').set({{ (float) $roweditinvoicedetails->subtotal }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.pvat').set({{ (float) $roweditinvoicedetails->vat }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.ptotal').set({{ (float) $roweditinvoicedetails->total }});
@if ($hasStones)
                $('.pstoneweight'+editcount).val(@json(number_format((float) ($roweditinvoicedetails->stone_weight ?? 0), (int) $weight_accuracy)));
                $('.pstonevalue'+editcount).val(@json(number_format((float) ($roweditinvoicedetails->stone_value ?? 0), (int) $amount_accuracy)));
@endif

                $('.pidreal'+editcount).val({{ (int) $roweditinvoicedetails->item_id }});
                $('.ptaxable'+editcount).val({{ (int) ($rowitembarcodeable->taxable ?? 0) }});
                $('.pbarcodeable'+editcount).val({{ (int) ($rowitembarcodeable->barcodeable ?? 0) }});
                if ($('.pbarcodeable'+editcount).val() == 1){

                    $('.pid'+editcount).data('selectize').setValue("{{ $roweditinvoicedetails->item_details_id }}" ,1);
                    $('.pqty'+editcount).attr("readonly","readonly");

                }else if ($('.pbarcodeable'+editcount).val() == 2){
                    $('.pid'+editcount).data('selectize').setValue("0{{ $roweditinvoicedetails->item_details_id }}" ,1);

                }
                $('.pid'+editcount).data('selectize').lock();


  @endforeach






});
</script>
@endpush
