{{-- Port of enterjournal.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ request()->fullUrl() }}">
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

            <h3 class="card-title">Enter Journal</h3>

            </div>

            <div class="col-md-3">
            </div>
            <div class="col-md-2">



            </div>

            <div class="col-md-3">

            </div>

            <div class="col-md-2">

            <h3 class="card-title" style="float:right"><b><span class="branchnameenterjournal">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" class="enterjournalbranch" name="enterjournalbranch" value="{{ $branch }}"/>


            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-6">
            <label>Journal #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="journalnumber" id="journalnumber"  value="{{ $nextjournalid }}" autocomplete="off" readonly>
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



          <select  class="form-control" name="currency" id="currency"   required>
                        <option value="{{ $currency }}" selected>{{ fetchcurrencyabb($currency) }}</option>
                            {!! fetchselectoption("tbl_currency","id","currency_abbreviation") !!}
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
                                <span class="input-group-text currency_abbchange" id="from_currency_abbchange"><b>{{ fetchcurrencyabb(1) }}<b></span>
                </div>

            </div>


            </div>





<div style="display:none">


<div class="col-md-1">
<label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
    <div class="input-group">
      <input  class="form-control autonumericexchangerate" name="exchangerateenterjournal" id="exchangerateenterjournal" type="text" autocomplete="off" value="1"   required>
      <div class="input-group-append">
        <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
      </div>
</div>
</div>


</div>



</div>






        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="saveenterjournal" name="saveenterjournal"  style="float:right">Save</button>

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

  var branch = {{ $branch !== null ? (int) $branch : 0 }};

if(branch == 0){

  $('#togopagemodalchoosebranch').val("{{ url('/enterjournal') }}?branch=");


      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });



}






  $(".from_account,.to_account").selectize();




  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());


   var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};

  var amount_accuracy = {{ (int) $amount_accuracy }};
  var currency = {{ (int) $currency }}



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
                          AutoNumeric.getAutoNumericElement('#exchangerateenterjournal').set(data['exchange_rate']);


                        }

    });


});

</script>
@endpush
