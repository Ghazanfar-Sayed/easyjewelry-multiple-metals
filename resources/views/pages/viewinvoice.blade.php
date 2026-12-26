{{-- Port of viewinvoice.php --}}
@extends('layouts.app')
{{-- Stones (App\Support\Stones): the Stone Wt / Stone Value columns and totals show only on an invoice with stones --}}
@php($hasStones = (float) ($roweditinvoice->totalstoneweight ?? 0) > 0 || collect($details)->contains(fn ($d) => (float) ($d['row']->stone_weight ?? 0) > 0))

@section('content')
<form type="action" method="post"  action="{{ url()->full() }}" >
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
            @include('partials.hedge-voucher-button', ['source' => 'invoice', 'id' => (int) $id])
            {{-- Port-era (FTA plan F8): a tax debit note on this invoice, or the print of this debit note --}}
            @if (\App\Support\DebitNote::isDebitNote($roweditinvoice))
              <a class="btn btn-default" href="{{ url('/debitnoteprint?id='.(int) $id) }}" target="_blank"><i class="fas fa-print"></i> Debit note {{ \App\Support\DebitNote::number($roweditinvoice) }}</a>
            @elseif (\App\Support\LegacyAccess::allows('createinvoice') && ! \App\Support\VoidedDocument::rowVoided($roweditinvoice))
              <a class="btn btn-default" href="{{ url('/debitnote?invoice='.(int) $id) }}"><i class="fas fa-file-medical"></i> Debit note</a>
            @endif
            @if ($rowuser->role == 1)
            <a class="btn btn-info" href="{{ url('/invoiceaudit') }}?invoice={{ (int) $id }}"><i class="fas fa-history"></i> Audit Log</a>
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

                <div class="col-md-1">

                  <h3 class="card-title">View Invoice</h3>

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
                <select class="form-control" name="invoicehedgetype" id="invoicehedgetype" style="width:100%;float:right;margin-left:1%" required >
                      <option value="" disabled selected>Select Type</option>
                      <option value="1" >Hedge</option>
                      <option value="2">W/O Hedge</option>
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
                      <input type="text" class="form-control" name="invoicenumber" id="invoicenumber"   autocomplete="off" readonly>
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
                  <input  class="form-control" name="currencyabb" id="currencyabb" value="{{ fetchcurrencyabb($roweditinvoice->currency) }}"  required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency" value="{{ $roweditinvoice->currency }}">
          </div>
            </div>



            <div class="col-md-3" style="display:none">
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
        <table id="table" class="table table-bordered tablemain" >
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
                  <span class="input-group-text currency_abbchange"><b>AED</b></span>
                  </div>
          </div>
          </div>


                    </br>
                    </br>
                    </br>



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

  var role  = {{ (int) $rowuser->role }};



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
            html+='<td><select class="form-control pid pid'+count+' " name="productdetailsid[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! $availableitems !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc pdesc'+count+' " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required readonly></td>';
            html+='<td><input type="text" class="form-control  pqty  pqty'+count+' autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity" min="0"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight'+count+' pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
@if ($hasStones)
            html+='<td><input type="text" class="form-control pstoneweight pstoneweight'+count+'" autocomplete="off" placeholder="Stone Wt" readonly></td>';
@endif
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td ><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making" style="display:none;"  readonly > <input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Subtotal Making"   readonly ></td>';
@if ($hasStones)
            html+='<td><input type="text" class="form-control pstonevalue pstonevalue'+count+'" autocomplete="off" placeholder="Stone Value" readonly></td>';
@endif
            html+='<td ><input type="text"   class="form-control psubtotal autonumericamountrow'+count+'" name="productsubtotal[]" autocomplete="off" placeholder="Subtotal"  required></td>';
            html+='<td ><input type="text"   class="form-control pvat autonumericamountrow'+count+'" name="productvat[]" autocomplete="off" placeholder="VAT"   readonly></td>';
            html+='<td ><input type="text"   class="form-control ptotal autonumericamountrow'+count+'" name="producttotal[]" autocomplete="off" placeholder="Total"  required></td>';
            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" class="ptaxable ptaxable'+count+'"><input style="display:none"  class="pidreal pidreal'+count+'" name="item_id[]"/><input style="display:none" class="pbarcodeable pbarcodeable'+count+'" name="productbarcodeable[]"> <input style="display:none" class="pgroupable pgroupable'+count+'" name="productgroupable[]"><input style="display:none" class="pgroupableachgweight pgroupableachgweight'+count+'"/ ></td>';

            html+='</tr>';

            html+='</tbody>';

            $('#table').append(html);



            $('.pid'+count).selectize({ maxItems: '1' });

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
                                                                tbody.find('.pidreal').val(data['item_id']);
                                                                tbody.find('.pbarcodeable').val(1);
                                                                tbody.find('.pgroupable').val(1);


                                                                    var ptype = 16;

                                                                    $.ajax({

                                                                          url:"{{ url('/ajax/ajaxedit') }}",
                                                                          method:"get",
                                                                          data:{id:data['in_ref_id'],did:data['in_ref_details_id'],type:ptype,in_type:data['in_type']},
                                                                          success:function(data){

                                                                            AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').set(data['sumqty']);
                                                                            AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({ maximumValue: Number(data['sumqty']) });

                                                                            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(data['sumgweight']);
                                                                            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(data['sumpweight']);
                                                                            tbody.find(".pgroupableachgweight").val( Number(data['sumgweight']) / Number(data['sumqty']) )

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
                                                                tbody.find('.pidreal').val(data['item_id']);
                                                                tbody.find('.pbarcodeable').val(1);
                                                                tbody.find('.groupable').val(2);


                                                                AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').set(1);
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(data['gweight']);
                                                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(data['pweight']);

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

             $(".pgweight,.ppurity").on('change keyup' , function(e){


                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                var val = tbody.find('.pgweight').val().replace(/,/g,'') * tbody.find('.ppurity').val().replace(/,/g,'');

                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(val);

             });

             $(".psubtotal").on('change keyup' , function(e){

                  var tbody = $(this).parent().parent().parent();
                  var rowcount = tbody.find(".pid").attr("id");


                  var vat_rate = {{ $vat_rate }};
                  if($('#invoicetax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                            vat_rate = 0;
                  }

                  var vat =  $(this).val().replace(/,/g,'') * (vat_rate / 100);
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

                      var subtotal =  $(this).val().replace(/,/g,'') / ( 1+ (vat_rate / 100) );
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

                  var vat = tbody.find(".psubtotal").val().replace(/,/g,'') * (vat_rate/100);
                  var total =  tbody.find(".psubtotal").val().replace(/,/g,'') * ( 1 + Number(vat_rate/100));

                  AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);
                  AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotal').set(total);



              });

              });

            $(document).on('change keyup','.psubtotal,.ptotal,.pgweight,.ppurity,#metalgrate,#metalozrate,#metalexchangerate,#exchangerateeditinvoice', function(){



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

                      var metalvalue = ( ( tbody.find(".ppweight").val().replace(/,/g,'') / grams_per_ounce_rate ) * ( $('#metalozrate').val().replace(/,/g,'')  ) ) / $('#exchangerateeditinvoice').val().replace(/,/g,'');


                      var totalmaking = Number(tbody.find(".psubtotal").val().replace(/,/g,'')) - Number(metalvalue);
                      var unitmaking = totalmaking/ tbody.find(".pgweight").val().replace(/,/g,'') ;


                      AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(unitmaking);
                      AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(totalmaking);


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
                if(role == 1){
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







  $('#invoicenumber').val({{ (int) $roweditinvoice->id }});

  $('#invoiceterm').val({{ (int) $roweditinvoice->invoiceterm }} );
  $('#invoicetype').val({{ (int) $roweditinvoice->invoicetype }} );
    $('#invoicehedgetype').val({{ (int) $roweditinvoice->invoicehedgetype }} );

  $('#invoicetax').val({{ (int) $roweditinvoice->invoicetax }} );
  $('#invoicerefnumber').val(@json((string) $roweditinvoice->invoicerefnumber));
  $('#invoicesalesman').val({{ (int) $roweditinvoice->salesman }} );

  AutoNumeric.getAutoNumericElement('#metalozrate').set({{ (float) $roweditinvoice->metalozrate }} );
  AutoNumeric.getAutoNumericElement('#metalgrate').set({{ (float) $roweditinvoice->metalgrate }} );
  AutoNumeric.getAutoNumericElement('#metalexchangerate').set({{ (float) $roweditinvoice->metalexchangerate }} );

  $('#date').val("{{ date('d/m/Y', strtotime($roweditinvoice->date)) }} ");
  $('.party').data('selectize').setValue({{ (int) $roweditinvoice->party }},1);


  AutoNumeric.getAutoNumericElement('#roundingamount').set({{ (float) $roweditinvoice->roundoff }} );


    var editcount = 0;
@foreach ($details as $d)
@php($roweditinvoicedetails = $d['row'])
                $('.btnadd').click();
                editcount++;


                $('.pdesc'+editcount).val(@json((string) $roweditinvoicedetails->description));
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
                $('.ptaxable'+editcount).val({{ $d['taxable'] }});
                $('.pbarcodeable'+editcount).val({{ $d['barcodeable'] }});
                if ($('.pbarcodeable'+editcount).val() == 1){

                    $('.pid'+editcount).data('selectize').setValue("{{ $roweditinvoicedetails->item_details_id }}" ,1);
                    $('.pqty'+editcount).attr("readonly","readonly");

                }else if ($('.pbarcodeable'+editcount).val() == 2){
                    $('.pid'+editcount).data('selectize').setValue("0{{ $roweditinvoicedetails->item_details_id }}" ,1);

                }
                $('.pid'+editcount).data('selectize').lock();


@endforeach

var editcountpayment = 0;
@foreach ($payments as $roweditpaymentdetails)
                $('.btnaddpayment').click();
                editcountpayment++;


                AutoNumeric.getAutoNumericElement('.autonumericamountrowpayment'+editcountpayment+'.paymentamount').set({{ (float) $roweditpaymentdetails->amount }});
                $('.paymentmethod'+editcountpayment).data('selectize').setValue("{{ $roweditpaymentdetails->method }}" ,1);
                $('.paymentbank'+editcountpayment).data('selectize').setValue("{{ $roweditpaymentdetails->bank_account }}" ,1);



@endforeach


                $.ajax({

                url:"{{ url('/ajax/ajaxgetpartybal') }}",
                method:"get",
                data:{id:{{ (int) $roweditinvoice->party }}},
                success:function(data){

                    if(data[2] + Number({{ (float) $roweditinvoice->credit }}) < 0){
                        $('#credit').attr("readonly", false);
                        AutoNumeric.getAutoNumericElement('#credit').update({ maximumValue: Number(Math.abs(data[2])) + Number({{ (float) $roweditinvoice->credit }}) });
                        $('.creditamount').html( Math.abs(data[2]) + Number({{ (float) $roweditinvoice->credit }}) );
                    }else{
                        $('#credit').attr("readonly", "readonly");
                        AutoNumeric.getAutoNumericElement('#credit').set(0);
                        $('.creditamount').html("");
                    }

                },dataType:"json"

                })

                AutoNumeric.getAutoNumericElement('#credit').set({{ (float) $roweditinvoice->credit }});








});
</script>
@endpush
