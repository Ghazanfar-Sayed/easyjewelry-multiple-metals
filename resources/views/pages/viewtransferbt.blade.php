{{-- Port of viewtransferbt.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="" >
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Bank Transfers</h1>
          </div>
          <div class="col-sm-6 text-right">
            @if (\App\Support\MoneyVoucher::canPrint('bank_transfer.print', $roweditbanktransferbt->creator))
            <a class="btn btn-success" href="{{ url('/banktransferprint?id='.(int) $id) }}" target="_blank"><i class="fas fa-print"></i> Print</a>
            @endif
            @if ($role == 1)
            <a class="btn btn-info" href="{{ url('/banktransferaudit') }}?transfer={{ (int) request()->query('id') }}"><i class="fas fa-history"></i> Audit Log</a>
            @endif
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

            <h3 class="card-title">View Transfer</h3>

            </div>

            <div class="col-md-8"></div>

            <div class="col-md-2">

            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-6">
            <label>Transfer #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="banktransfernumber" id="banktransfernumber"  autocomplete="off" readonly>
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




      <br>

      <div class="col-md-12">
      <label>&nbsp;</label>
            <div class="input-group mb-3">
            <div class="input-group-prepend" >
                            <span class="input-group-text" ><b>Memo</b></span>
                        </div>
                        <input type="text" class="form-control memo" id="memo" name="memo"  autocomplete="off">

            </div>

    </div>



            <div class="col-md-6">
                        <label>From Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group" >
                            <select  class="form-control from_bank_account" name="from_bank_account" id="from_bank_account" autocomplete="off"   required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount(0, 1, 1) !!}</select>
                            <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-university" style="color:black"></i></span>
                            </div>

                    </div>
            </div>

            <div class="col-md-6">


            <label>&nbsp;</label>
                <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Amount</b></span>
                            </div>
                            <input type="text" class="form-control autonumericamount" id="amount" name="amount"   autocomplete="off" required>
                            <div class="input-group-append">
                                <span class="input-group-text currency_abbchange" id="from_currency_abbchange"><b>{{ fetchcurrencyabb(1) }}<b></span>
                </div>

            </div>

            </div>

    </div>
    <div class="row">







        <div class="col-md-12">

            <label>To Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" >
                  <select  class="form-control to_bank_account" name="to_bank_account" id="to_bank_account" autocomplete="off"   required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount(0, 1, 1) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-university" style="color:black"></i></span>
                  </div>

          </div>

        </div>


        </div>
    <div class="row">






            <div class="col-md-6">
            <label>&nbsp;</label>
                <div class="input-group mb-3">
                <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Exchange Rate</b></span>
                            </div>
                            <input  class="form-control autonumericexchangerate" name="exchangerateeditbanktransfer" id="exchangerateeditbanktransfer" type="text" autocomplete="off" value="1"   required>

                </div>
            </div>

            <div class="col-md-6">


            <label>&nbsp;</label>
                <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Amount</b></span>
                            </div>
                            <input type="text" class="form-control autonumericamount" id="to_amount" name="to_amount"  autocomplete="off" readonly>
                            <div class="input-group-append">
                                <span class="input-group-text currency_abbchange" id="to_currency_abbchange"><b>{{ fetchcurrencyabb(1) }}<b></span>
                </div>

            </div>



            </div>


            <input style="display:none" id="from_currency">
            <input style="display:none" id="to_currency">













        <br>


        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-danger btn-flat"  style="float:left">Back</button>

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






  $(".from_bank_account,.to_bank_account").selectize();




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


  $('.from_bank_account,.to_bank_account').on('change', function() {

    if($(this).attr("id") == "from_bank_account"){

        $('.to_bank_account').data('selectize').setValue('',true);


    }else if($(this).attr("id") == "to_bank_account"){
        if (  $('.from_bank_account').val() == $('.to_bank_account').val() ){

                              swal("Please try again !", "Same Bank Selected", "error");
                              $('.to_bank_account').data('selectize').setValue('',true);
                              return;
        }
    }

    var ptype = 13;
    var pid = $(this).val();
    var elementid = $(this).attr("id");



                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){


                            if(elementid == "from_bank_account"){

                                $('#from_currency').val( data['currency'] );
                                $('#from_currency').change();

                            }else if(elementid == "to_bank_account"){

                                $('#to_currency').val( data['currency'] );
                                $('#to_currency').change();


                            }

                                if (  $('#from_currency').val() != 1 && $('#to_currency').val() != 1 && ($('#from_currency').val() != $('#to_currency').val()) && $('.from_bank_account').val() != '' && $('.to_bank_account').val() != ''   ){

                            swal("Please try again !", "One Bank Should Be Primary Currency", "error");
                            $('.to_bank_account').data('selectize').setValue('',true);
                            return;
                            }










                          }

                    });





  });

  $('#from_currency,#to_currency').on('change', function() {

    var ptype = 2;
    var pid = $(this).val();
    var elementid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){


                            if(elementid== "from_currency"){

                                $('#from_currency_abbchange').html('<b>'+data['currency_abbreviation']+'</b>');

                            }else if (elementid == "to_currency"){

                                $('#to_currency_abbchange').html('<b>'+data['currency_abbreviation']+'</b>');




                            }


                          }

                    });


  });

  $('#exchangerateeditbanktransfer,#amount').on('change keyup', function() {

    var exchange_rate = $('#exchangerateeditbanktransfer').val().replace(/,/g,'');
    var amount = $('#amount').val().replace(/,/g,'');

    AutoNumeric.getAutoNumericElement('#to_amount').set(amount * exchange_rate );

   });





   $('#banktransfernumber').val({{ (int) $roweditbanktransferbt->id }});
   $('#date').val("{{ date('d/m/Y', strtotime($roweditbanktransferbt->date)) }} ");
   $('#memo').val({!! json_encode((string) $roweditbanktransferbt->memo.' ') !!});


   $('.from_bank_account').data('selectize').setValue({{ (int) $roweditbanktransferbt->from_bank_account }});
   AutoNumeric.getAutoNumericElement('#amount').set({{ (float) $roweditbanktransferbt->amount }} );


   $('.to_bank_account').data('selectize').setValue({{ (int) $roweditbanktransferbt->to_bank_account }});

   AutoNumeric.getAutoNumericElement('#exchangerateeditbanktransfer').set({{ (float) $roweditbanktransferbt->exchangerate }} );
   AutoNumeric.getAutoNumericElement('#to_amount').set({{ (float) $roweditbanktransferbt->to_amount }} );






});
</script>
@endpush
