{{-- Port of fixmetal.php --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)

@section('content')
<form type="action" method="post" action="{{ url('/fixmetal?branch='.$branch) }}">
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Fixing</h1>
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

              <div class="col-md-2">

              <h3 class="card-title">Fix Metal</h3>

              </div>

              <div class="col-md-3">
                </div>


                  <div class="col-md-2">
                <select class="form-control" name="typefixmetal" id="typefixmetal" style="width:100%;float:right;margin-left:1%" required>
                      <option value="" disabled >Select Type</option>
                      <option value="0" selected>Buy (Currency to Metal)</option>
                      <option value="1">Sell (Metal to Currency)</option>
                  </select>

            </div>

              {{-- the metal type (App\Support\Metal; one the branch trades): which sheet of the Trial Balance this fixing is on --}}
              <div class="col-md-3">
                <select class="form-control" name="metal" id="metalfixmetal" style="width:60%" required>
                  @foreach (\App\Support\Metal::options($branch) as $value => $label)
                    <option value="{{ $value }}" @selected($value === \App\Support\Metal::GOLD)>{{ $label }}</option>
                  @endforeach
                </select>
                </div>

            <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnamefixmetal">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" name="fixmetalbranch" value="{{ $branch }}"/>
            </div>



          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Fixing #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="fixingnumber" id="fixingnumber"  value="{{ $rowfixmetalid->Auto_increment ?? '' }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

            <div class="col-md-2">
               <label>Fixing Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="fixingrefnumber" id="fixingrefnumber"  value="" autocomplete="off" >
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
                        <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" required>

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

                <label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                        <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" required>

                        <div class="input-group-append">
                        <span class="input-group-text"><b>$</b></span>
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
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-party-button')
                <div class="input-group" >
                  <select  class="form-control party"  name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
                @include('partials.add-party-hint')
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
                  <input  class="form-control autonumericexchangerate" name="exchangeratefixmetal" id="exchangeratefixmetal" type="text" autocomplete="off" value="1"   required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
            </div>


      </div>


        <br>
        <br>
        <div class="input-group mb-3">
        <div class="input-group-prepend" >
                            <span class="input-group-text" ><b>Memo</b></span>
                        </div>
                        <input type="text" class="form-control memo" id="memo" name="memo" aria-label="Memo" autocomplete="off">

        </div>

        <br>

        <div class="row">


            <div class="col-md-6">
                <div class="input-group mb-3">
                <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Pure Weight</b></span>
                            </div>
                            <input  class="form-control autonumericweight pweight" name="pweight" id="pweight" type="text" autocomplete="off"  required>
                            <div class="input-group-append">
                                <span class="input-group-text"><b>g</b></span>
                </div>

                </div>
            </div>

            <div class="col-md-6">

                <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Amount</b></span>
                            </div>
                            <input type="text" class="form-control autonumericamount amount" id="amount" name="amount"  autocomplete="off" >
                            <div class="input-group-append">
                                <span class="input-group-text currency_abbchange" id="to_currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                </div>

            </div>



            </div>






        </div>
        <!-- /.card-body -->

        {{-- the customer message of this fixing's hedge voucher --}}
        <div class="px-3">@include('partials.hedge-voucher-message', ['stored' => null])</div>

        <div class="card-footer">
        {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew) in place of the legacy Save --}}
        @include('partials.save-buttons', ['name' => 'savefixmetal', 'value' => '1', 'id' => 'savefixmetal'])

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


  var branch = {{ $branch != null ? (int) $branch : 0 }};

  if(branch == 0){

    $('#togopagemodalchoosebranch').val("{{ url('/fixmetal') }}?branch=");


        $('#choosebranchmodal').modal({
                backdrop: 'static',
                keyboard: false
            });



  }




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
                            AutoNumeric.getAutoNumericElement('#exchangeratefixmetal').set(data[5]);
                            $("#exchangeratefixmetal").change();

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


  $(document).on('change keyup','.pweight,#metalgrate,#metalozrate,#metalexchangerate,#exchangeratefixmetal', function(){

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



            // grams_per_ounce_rate is the stored 31.1035 x 0.27218291, so the USD -> AED
            // conversion already sits inside the divisor: nothing may apply metalexchangerate
            // on top of it (README, "seeded rates match the page arithmetic").
            var metalvalue = ( ( $(".pweight").val().replace(/,/g,'') / grams_per_ounce_rate ) * (  $('#metalozrate').val().replace(/,/g,'')  ) ) / $('#exchangeratefixmetal').val().replace(/,/g,'');

            AutoNumeric.getAutoNumericElement('.amount').set(metalvalue);




        });


  // a fixing is for one metal at its own rate (App\Support\Metal; FixMetalForm::defaultOzRate()): picking
  // another metal re-defaults the rate, Gold to the navbar gold rate, any other metal to its own rate
  // per pure gram (window.ejMetalTypeRates) as Rate (g), which sets Rate (Ounce) and the amount
  $(document).on('change', '#metalfixmetal', function () {
      var metal = Number($(this).val());
      if (metal === window.ejGoldMetal) {
          AutoNumeric.getAutoNumericElement('#metalozrate').set({{ (float) fetchgoldrate() }});
          $('#metalozrate').change();
      } else {
          AutoNumeric.getAutoNumericElement('#metalgrate').set(Number((window.ejMetalTypeRates || {})[metal] || 0));
          $('#metalgrate').change();
      }
  });

         var goldrate = {{ (float) fetchgoldrate() }};
      if (goldrate != 0){
        AutoNumeric.getAutoNumericElement('#metalozrate').set(goldrate);
        $('#metalozrate').change();

      }




});
</script>
@endpush
