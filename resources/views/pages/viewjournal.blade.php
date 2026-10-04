{{-- Port of viewjournal.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ request()->fullUrl() }}" >
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
          @if ($role == 1)
          <div class="col-sm-6 text-right">
            <a class="btn btn-info" href="{{ url('/journalaudit') }}?journal={{ (int) $id }}"><i class="fas fa-history"></i> Audit Log</a>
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

            <h3 class="card-title">View Journal</h3>

            </div>

            <div class="col-md-3">
            </div>
            <div class="col-md-2">



            </div>

            <div class="col-md-3">

            </div>

            <div class="col-md-2">

            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-6">
            <label>Journal #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="journalnumber" id="journalnumber"  value="" autocomplete="off" readonly>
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

        <div class="col-md-3">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled style="display:none">



                  <select  class="form-control" name="currency" id="currency"   required readonly tabindex="-1" style="pointer-events:none">
                                <option value="{{ $currency }}" selected>{{ fetchcurrencyabb($currency) }}</option>

                                </select>


                                <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>
            </div>
            </div>




            <div class="col-md-3">
              <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <div class="input-group" >
                  <select  class="form-control from_account" name="from_account" id="from_account" autocomplete="off"   required><option value="" disabled selected>Select Account</option>{!! fetchselectaccount($branch,1,0,$currency) !!}{!! fetchselectaccount($branch,2,0,$currency) !!}{!! fetchselectparty($branch,0,$currency,1,1) !!}</select>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                    </div>

            </div>
              </div>

              <div class="col-md-3">
              <label>To</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <div class="input-group" >
                  <select  class="form-control to_account" name="to_account" id="to_account" autocomplete="off"   required><option value="" disabled selected>Select Account</option>{!! fetchselectaccount($branch,1,0,$currency) !!}{!! fetchselectaccount($branch,2,0,$currency) !!}{!! fetchselectparty($branch,0,$currency,1,1) !!}</select>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                    </div>

            </div>
              </div>

              <div class="col-md-3">

<label>Amount</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>


<div class="input-group mb-3">
                <div class="input-group-prepend" >
                </div>
                <input type="text" class="form-control autonumericamount" id="amount" name="amount"   autocomplete="off" required>
                <div class="input-group-append">
                    <span class="input-group-text currency_abbchange" id="from_currency_abbchange"><b>{{ fetchcurrencyabb($currency) }}<b></span>
    </div>

</div>


</div>






              <div style="display:none">

                    <div class="row">


                        <div class="col-md-1">
                        <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              <input  class="form-control autonumericexchangerate" name="exchangerateeditjournal" id="exchangerateeditjournal" type="text" autocomplete="off" value="{{ $roweditjournal->exchangerate ?? '' }}"   required>
                              <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                              </div>
                      </div>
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
<script>
$(document).ready (function (){




  $(".from_account,.to_account").selectize();

  $(".party").selectize();


  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })


  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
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




    $('#taxtype').val({{ $roweditjournal->taxtype ?? '' }});

    $('#journalnumber').val({{ $roweditjournal->id ?? '' }});
    $('#date').val("{{ date('d/m/Y', strtotime((string) ($roweditjournal->date ?? '')) ?: 0) }} ");

    if({{ (int) ($roweditjournal->from_party ?? 0) }} == 1){
      $('#from_account').data('selectize').setValue("P-{{ $roweditjournal->from_account ?? '' }}" ,1);

     }else{
      $('#from_account').data('selectize').setValue("{{ $roweditjournal->from_account ?? '' }}" ,1);

     }


     if({{ (int) ($roweditjournal->to_party ?? 0) }} == 1){
      $('#to_account').data('selectize').setValue("P-{{ $roweditjournal->to_account ?? '' }}" ,1);

     }else{
      $('#to_account').data('selectize').setValue("{{ $roweditjournal->to_account ?? '' }}" ,1);

     }
    $('#memo').val("{!! addslashes((string) ($roweditjournal->memo ?? '')) !!} ");

    AutoNumeric.getAutoNumericElement('#amount').set({{ (float) ($roweditjournal->amount ?? 0) }});






});
</script>
@endpush
