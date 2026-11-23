{{-- Port of viewexpense1.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ request()->fullUrl() }}" >
  <x-edit-guard doc="expense_line" />
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Cheques</h1>
          </div>
          {{-- E-invoicing register (B2): the badge and Post button of the cheque this line belongs to --}}
          @if ($roweditexpense && ($einvoiceCheque = \App\Support\PostedDocument::row('expense', $roweditexpense->expense_id)))
          <div class="col-sm-6 text-right">
            @include('partials.einvoice-status', ['type' => 'expense', 'row' => $einvoiceCheque])
          </div>
          @endif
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

            <h3 class="card-title">View Cheque</h3>

            </div>

            <div class="col-md-3">
            </div>
            <div class="col-md-2">

            <select class="form-control" name="taxtype" id="taxtype"  style="width:100%;float:right;margin-left:1%"  required>
                      <option value="" disabled selected>Select Taxation</option>
                      <option value="1" >Tax</option>
                      <option value="2" >Tax-Free</option>
            </select>

            </div>

            <div class="col-md-3">

            </div>

            <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnameenterexpense">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" class="enterexpensebranch" name="enterexpensebranch" value="{{ $branch }}"/>
            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-6">
            <label>Cheque #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="expensenumber" id="expensenumber"  value="" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>





          </div>


          <br>

<div class="row">



    <div class="col-md-4">
      <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
          <div class="input-group" >
            <select  class="form-control expense_account" name="expense_account" id="expense_account" autocomplete="off"   required><option value="" disabled selected>Select Account</option>{!! fetchselectaccount($branch,1) !!}{!! fetchselectaccount($branch,2) !!}</select>
            <div class="input-group-append">
              <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
            </div>

    </div>
      </div>

      <div class="col-md-4">
      <label>To</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
          <div class="input-group" >
            <select  class="form-control bank_account" name="bank_account" id="bank_account" autocomplete="off"   required><option value="" disabled selected>Select Account</option>{!! fetchselectaccount($branch,1) !!}{!! fetchselectaccount($branch,2) !!}</select>
            <div class="input-group-append">
              <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
            </div>

    </div>
      </div>



      <div class="col-md-4">
      <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
          <div class="input-group" >
            <select  class="form-control party" name="party" id="party" autocomplete="off"  ><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
            <div class="input-group-append">
              <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
            </div>

    </div>
      </div>


      <div style="display:none">

            <div class="row">



                <div class="col-md-2">
                <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                    <input  class="form-control" name="currencyabb" id="currencyabb" value="{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}"  required disabled>

                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                      </div>

                      <input style="display:none" name="currency" id="currency" value="{{ $roweditexpense->currency ?? '' }}">
              </div>
                </div>

                <div class="col-md-1">
                <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input  class="form-control autonumericexchangerate" name="exchangerateeditexpense" id="exchangerateeditexpense" type="text" autocomplete="off" value="{{ $roweditexpense->exchangerate ?? '' }}"   required>
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                      </div>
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

        <div class="row">

        <div class="col-md-4">
                <div class="input-group">
                                                  <div class="input-group-prepend" >
                                                      <span class="input-group-text" ><b>Subtotal</b></span>
                                                  </div>
                                                  <input type="text" class="form-control autonumericamount subtotal" id="subtotal" name="subtotal" autocomplete="off" required>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}</b></span>
                            </div>
                    </div>
          </div>


        <div class="col-md-4">
                <div class="input-group">
                                                  <div class="input-group-prepend" >
                                                      <span class="input-group-text" ><b>VAT</b></span>
                                                  </div>
                                                  <input type="text" class="form-control autonumericamount vat" id="vat" name="vat" autocomplete="off" readonly>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}</b></span>
                            </div>
                    </div>
          </div>


        <div class="col-md-4">
                <div class="input-group">
                                                  <div class="input-group-prepend" >
                                                      <span class="input-group-text" ><b>Total</b></span>
                                                  </div>
                                                  <input type="text" class="form-control autonumericamount total" id="total" name="total" autocomplete="off" required>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}</b></span>
                            </div>
                    </div>

        </div>


      </div>




        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-danger btn-flat" onclick="window.history.go(-1); return false;"  style="float:left">Back</button>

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
<script>
$(document).ready (function (){


var branch = {{ (int) $branch }};

if(branch == 0){

  $('#togopagemodalchoosebranch').val("{{ url('/enterexpense') }}?branch=");


      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });



}


  $(".expense_account,.bank_account").selectize();

  $(".party").selectize();





  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })


  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};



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


  $('.expense_account').on('change', function() {

    var ptype = 13;
    var pid = $(this).val();

              $('.bank_account').data('selectize').setValue('',true);

                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                            $('#currency').val( data['currency'] );
                            $('#currency').change();


                          }

                    });





  });

  $('#currency').on('change', function() {

    var ptype = 2;
    var pid = $(this).val();

                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                            $('#currencyabb').val(data['currency_abbreviation']);
                            $('.currency_abbchange').html('<b>'+data['currency_abbreviation']+'</b>');
                            AutoNumeric.getAutoNumericElement('#exchangerateeditexpense').set(data['exchange_rate']);


                          }

                    });


  });


  $('.bank_account').on('change', function() {

      var ptype = 13;
      var pid = $(this).val();


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                            if (  $('#currency').val() != data['currency'] ){
                              swal("Please try again !", "Wrong Bank Selected", "error");
                              $('.bank_account').data('selectize').setValue('',true);
                            }


                          }

                    });



   });

   $(".subtotal").on('change keyup' , function(e){


      var vat_rate = {{ (float) $vat_rate }};
      if($('#taxtype').val() == 2){
                vat_rate = 0;
      }

      var vat =  $(this).val().replace(/,/g,'') * (vat_rate / 100);
      var total = Number(vat) + Number($(this).val().replace(/,/g,''))


      AutoNumeric.getAutoNumericElement('.vat').set(vat);
      AutoNumeric.getAutoNumericElement('.total').set(total);

      });

      $(".total").on('change keyup' , function(e){


          var vat_rate = {{ (float) $vat_rate }};
          if($('#taxtype').val() == 2){
                  vat_rate = 0;
          }

          var subtotal =  $(this).val().replace(/,/g,'') / ( 1+ (vat_rate / 100) );
          var vat = Number($(this).val().replace(/,/g,'')) -  Number(subtotal);

          AutoNumeric.getAutoNumericElement('.subtotal').set(subtotal);
          AutoNumeric.getAutoNumericElement('.vat').set(vat);

      });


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



    $('#taxtype').val({{ $roweditexpense->taxtype ?? '' }});

    $('#expensenumber').val({{ $roweditexpense->id ?? '' }});
    $('#date').val("{{ date('d/m/Y', strtotime((string) ($roweditexpense->date ?? '')) ?: 0) }} ");

    $('#expense_account').data('selectize').setValue("{{ $roweditexpense->expense_account ?? '' }}" ,1);
    $('#party').data('selectize').setValue("{{ $roweditexpense->party ?? '' }}" ,1);

    $('#memo').val("{!! addslashes((string) ($roweditexpense->memo ?? '')) !!} ");
    $('#bank_account').data('selectize').setValue("{{ $roweditexpense->bank_account ?? '' }}" ,1);

    AutoNumeric.getAutoNumericElement('.subtotal').set({{ (float) ($roweditexpense->subtotal ?? 0) }});
    AutoNumeric.getAutoNumericElement('.vat').set({{ (float) ($roweditexpense->vat ?? 0) }});
    AutoNumeric.getAutoNumericElement('.total').set({{ (float) ($roweditexpense->total ?? 0) }});





});
</script>
@endpush
