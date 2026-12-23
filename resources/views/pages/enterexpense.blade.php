{{-- Port of enterexpense.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ request()->fullUrl() }}">
@csrf
{{-- e-invoicing W3: opened from a received e-invoice (banner, header pre-filled, linked on save) --}}
@include('partials.einvoice-received-banner', ['receivedPrefill' => $receivedPrefill ?? null, 'receivedType' => 'expense',
    'receivedBranch' => $pagebranch ?? $branch ?? null, 'receivedRate' => '#exchangerateenterexpense'])

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Cheques</h1>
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

            <h3 class="card-title">Enter Cheque</h3>

            </div>

            <div class="col-md-3">
            </div>
            <div class="col-md-2">

            <select class="form-control" name="taxtype" id="taxtype"  style="width:100%;float:right;margin-left:1%"  required>
                      <option value="" disabled>Select Taxation</option>
                      <option value="1" selected>Tax</option>
                      <option value="2" >Tax-Free</option>
            </select>

            </div>

            <div class="col-md-3">

            @include('partials.cheque-payment-mode')

            </div>

            <div class="col-md-2">

            <h3 class="card-title" style="float:right"><b><span class="branchnameenterexpense">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" class="enterexpensebranch" name="enterexpensebranch" value="{{ $branch }}"/>

            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-3">
            <label>Voucher #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="expensenumber" id="expensenumber"  value="{{ $nextexpenseid }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-3">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          @include('partials.cheque-number')





          </div>


        <br>

        <div class="row">

        <div class="col-md-4">
    <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <div class="input-group">
        <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled style="display:none">



          <select  class="form-control" name="currency" id="currency"   required>
                        <option value="{{ $currency }}" selected>{{ fetchcurrencyabb($currency) }}</option>
                            {!! fetchselectoption("tbl_currency","id","currency_abbreviation") !!}
                        </select>


                        <div class="input-group-append">
            <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
          </div>
    </div>
    </div>



          <div class="col-md-4 cheque-bank">
            <label>Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-account-button', ['accountType' => 1])
                <div class="input-group" >
                  <select  class="form-control expense_account" name="expense_account" id="expense_account" autocomplete="off"   required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount($branch,1,0,$currency) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
                @include('partials.add-account-hint')
            </div>





            <div class="col-md-4">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> <small class="text-danger cheque-party-required" style="display:none">credited with the total</small>
                <div class="input-group" >
                  <select  class="form-control party" name="party" id="party" autocomplete="off"  ><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch,0,$currency,0,0) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
            </div>






<div style="display:none">


<div class="col-md-1">
<label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
    <div class="input-group">
      <input  class="form-control autonumericexchangerate" name="exchangerateenterexpense" id="exchangerateenterexpense" type="text" autocomplete="off" value="1"   required>
      <div class="input-group-append">
        <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
      </div>
</div>
</div>


</div>



</div>


        <br>
        <br>


        <div class="row">

            <div class="col-md-12">

               <div class="input-group mb-3">
                <div class="input-group-prepend" >
                                    <span class="input-group-text" ><b>Memo</b></span>
                                </div>
                                <input type="text" class="form-control memo" id="memo" name="memo" aria-label="Memo" autocomplete="off">

                </div>
            </div>

        </div>




      <br>
        <br>
        <table id="table" class="table table-bordered">
          <thead>
            <th width="60%">Account</th>
            <th width="20%">Memo</th>
            <th>Amount</th>
            <th title="Untick when the VAT of the line cannot be recovered (e.g. entertainment): it is then a cost, not input VAT">VAT recoverable</th>



            <th>
            </th>
          </thead>

        </table>

        <a  class="btn btn-success  btnadd" name="add" role="button" style="float:right;margin:0.1%;"><i   class="fas fa-plus"></i></a>



        <br>
        <br>



        <div class="row">

        <div class="col-md-4">

          </div>


        <div class="col-md-4">

          </div>


        <div class="col-md-4">

        <label><b>Subtotal</b></label>


        <div class="input-group">

                                                  <input type="text" class="form-control autonumericamount subtotal" id="subtotal" name="subtotal" autocomplete="off" required readonly>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                            </div>
                    </div>




<label><b>VAT</b></label>


                    <div class="input-group">

                                                  <input type="text" class="form-control autonumericamount vat" id="vat" name="vat" autocomplete="off" readonly>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                            </div>
                    </div>

                    <label><b>Total</b></label>

                <div class="input-group">

                                                  <input type="text" class="form-control autonumericamount total" id="total" name="total" autocomplete="off" readonly required>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                            </div>
                    </div>

        </div>


      </div>

        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew) in place of the legacy Save --}}
        @include('partials.save-buttons', ['name' => 'saveenterexpense', 'value' => '1', 'id' => 'saveenterexpense'])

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
@php
  // the Add Account button + hint inside the new-row template below, as single-line strings
  $addAccountButton = trim((string) preg_replace('/\s*\R\s*/', ' ', (string) view('partials.add-account-button', ['accountType' => 2])));
  $addAccountHint = trim((string) preg_replace('/\s*\R\s*/', ' ', (string) view('partials.add-account-hint')));
@endphp
<script>


$(document).ready (function (){


  var branch = {{ $branch !== null ? (int) $branch : 0 }};

if(branch == 0){

  $('#togopagemodalchoosebranch').val("{{ url('/enterexpense') }}?branch=");


      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });



}





  $(".expense_account,.bank_account").selectize();

  $(".party").selectize();

@include('partials.cheque-payment-js')





  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());



  var amount_accuracy = {{ (int) $amount_accuracy }};
  var currency = {{ (int) $currency }};
  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};



  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);


    const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);




  $(document).on('change ','#currency', function(){
      if ($(this).val() != currency){
        window.location = window.location.pathname+"?branch="+branch+"&currency="+$(this).val();
      }

  })



  var ptype = 2;
  var pid = $('#currency').val();

              $.ajax({

                        url:"{{ url('/ajax/ajaxedit') }}",
                        method:"get",
                        data:{id:pid,type:ptype},
                        success:function(data){

                          $('#currencyabb').val(data['currency_abbreviation']);
                          $('.currency_abbchange').html('<b>'+data['currency_abbreviation']+'</b>');
                          AutoNumeric.getAutoNumericElement('#exchangerateenterexpense').set(data['exchange_rate']);


                        }

    });


var count = 0;
   $(document).on('click','.btnadd', function(){
            count ++;

            var html='';
            html+='<tbody>';

            html+='<tr>';
            html+='<td><select class="form-control pto pto'+count+'" id="'+count+'" name="bank_account[]"   style="width:100%" required><option value="" disabled selected>Select Account</option>{!! fetchselectaccount($branch,2,0,$currency) !!}</select><div style="overflow:hidden">{!! $addAccountButton !!}</div>{!! $addAccountHint !!}</td>';
            html+='<td><input type="text"  class="form-control  memoi memoi'+count+'" name="memoi[]" autocomplete="off" placeholder="Memo"></td>';

            html+='<td><input type="text"  class="form-control amount autonumericrowamount'+count+'" name="amount[]" autocomplete="off" placeholder="Amount"></td>';
            // FTA plan R1.2: "VAT not recoverable" — the VAT of the line is a cost, not input VAT
            html+='<td><select class="form-control vatrecoverable vatrecoverable'+count+'" name="vat_recoverable[]"><option value="1">Yes</option><option value="0">No (a cost)</option></select></td>';
            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%"><i class="fas fa-trash"></i></a></td>';

            html+='</tr>';



            html+='</tbody>';

            $('#table').append(html);

            AutoNumeric.multiple(".autonumericrowamount"+count,null, autonumericamount);

            $('.pto'+count).selectize();


  });

      $(document).on('change keyup ','.amount', function(){

        totalamount = 0;

        $('.amount').each(function(i) {
          var value = $(this).val().replace(/,/g,'')
          totalamount = totalamount + Number(value);
        });

        var vat_rate = {{ (float) $vat_rate }};

            if($('#taxtype').val() == 2){
                  vat_rate = 0;
            }


            var subtotal = totalamount;
            var vat = totalamount * (vat_rate/100);
            var total =  totalamount * ( 1 + Number(vat_rate/100));


            AutoNumeric.getAutoNumericElement('.subtotal').set(subtotal);
            AutoNumeric.getAutoNumericElement('.vat').set(vat);
            AutoNumeric.getAutoNumericElement('.total').set(total);


      })

      $(document).on('change keyup','#taxtype', function(){

            var vat_rate = {{ (float) $vat_rate }};
            if($('#taxtype').val() == 2){
                  vat_rate = 0;
            }

            var vat = $(".subtotal").val().replace(/,/g,'') * (vat_rate/100);
            var total =  $(".subtotal").val().replace(/,/g,'') * ( 1 + Number(vat_rate/100));

            AutoNumeric.getAutoNumericElement('.vat').set(vat);
            AutoNumeric.getAutoNumericElement('.total').set(total);



          });


          $(document).on('click','.btnremove', function(){

          $(this).closest('tbody').remove();

          })

});

</script>
@endpush
