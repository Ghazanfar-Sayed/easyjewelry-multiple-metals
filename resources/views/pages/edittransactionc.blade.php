{{-- Port of edittransactionc.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/edittransactionc?id='.$id) }}" >
  <x-edit-guard doc="transaction_currency" />
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Currency Transactions</h1>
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

                <h3 class="card-title">Edit Transaction</h3>

                </div>

                <div class="col-md-8"></div>

                <div class="col-md-2">
                <h3 class="card-title" style="float:right"><b><span class="branchnameedittransactionc">{{ fetchbranchname($branch) }}</span></b></h3>
                <input style="display:none" name="edittransactioncbranch" value="{{ $branch }}"/>
                </div>

                </div>

            </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Transaction #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="transactionnumber" id="transactionnumber"  autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>


            <div class="col-md-2">
               <label>Transaction Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="transactionrefnumber" id="transactionrefnumber"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">

          </div>
          <div class="col-md-2">
            {{-- PORT-ERA ADDITION: the kind is fixed on edit (App\Support\CurrencyTransactionKind) --}}
            <label>Kind</label>
            <div class="input-group">
            <select class="form-control" id="kind" disabled>
            @foreach (\App\Support\CurrencyTransactionKind::OPTIONS as $kindvalue => $kindlabel)
            <option value="{{ $kindvalue }}" @selected($kind === $kindvalue)>{{ $kindlabel }}</option>
            @endforeach
            </select>
            </div>

          </div>
          <div class="col-md-2 normal-only">
                    <label>Type </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control" name="type" id="type"  required>
                        <option value="" disabled selected>Select Type</option>
                        <option value="1">Pay</option>
                        <option value="2">Receive</option>
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                        </div>
          </div>
        </div>
          <div class="col-md-2 normal-only">
                        <label>Method </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control" name="method" id="method"  required>
                        <option value="" disabled selected>Select Method</option>
                        <option value="1">Cash</option>
                        <option value="2">Credit/Debit Card</option>
                        <option value="3">Zelle</option>
                        <option value="4">Cheque</option>
                        <option value="5">Bank Wire</option>
                        <option value="6">PDC</option>

                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-hand-holding-usd" style="color:black"></i></span>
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
            <label id="partylabel">Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-party-button')
                <div class="input-group" >
                  <select  class="form-control party" name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}<option value="0">Federal Tax Authority</option></select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
                @include('partials.add-party-hint')
            </div>

            <div class="col-md-4">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled>
                {{-- PORT-ERA ADDITION (user decision 2026-11-18): the Federal Tax Authority has no currency of its own — the
                     payment's currency is picked here (that of the bank used, AED by default); pages.partials.fta-currency-js --}}
                <select class="form-control" id="ftacurrency" aria-label="Currency" autocomplete="off" style="display:none">{!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}</select>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency">
          </div>
            </div>

</div>


        <br>
        <br>
        @include('pages.partials.p2p-currency-fields')
        <div class="input-group mb-3">
        <div class="input-group-prepend" >
                            <span class="input-group-text" ><b>Memo</b></span>
                        </div>
                        <input type="text" class="form-control memo" id="memo" name="memo" aria-label="Memo" autocomplete="off">

        </div>

        <div class="row normal-only">
            <div class="col-md-6">
            <div class="input-group mb-3">

                        <div class="input-group-prepend" >
                            <span class="input-group-text" ><b>Cheque Date</b></span>
                        </div>
                        <input type="text" class="form-control chequedate" id="chequedate" name="chequedate" aria-label="Cheque Date" autocomplete="off" readonly>

                        </div>
            {{-- App\Support\PostDatedCheque --}}
            <small class="form-text text-muted" style="margin-top:-12px">PDC: enter the cheque date. On a payment the bank goes down on that date.</small>

            </div>
            <div class="col-md-6">
                        <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text "><b>Cheque #</b></span>
                            </div>
                            <input type="text" class="form-control chequenumber"  id="chequenumber" name="chequenumber"  aria-label="Cheque #" autocomplete="off" readonly>

                            </div>

            </div>
        </div>

        <br>

        <div class="row">
            <div class="col-md-4 normal-only">
            <div class="input-group mb-3">

              <div class="input-group-prepend" >
                  <span class="input-group-text" ><b>Bank</b></span>
              </div>
              <select  class="form-control bank_account" name="bank_account" id="bank_account" autocomplete="off"   required><option value="" disabled selected>Select Bank</option>{!! fetchselectaccount($branch, 1) !!}</select>

              </div>

            </div>
            <div class="col-md-4">
                        <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Amount</b></span>
                            </div>
                            <input type="text" class="form-control autonumericamount" id="amount" name="amount" aria-label="Amount" autocomplete="off" required>
                            <div class="input-group-append">
                                <span class="input-group-text currency_abbchange"><b>{{ $rowcurrencyeditransactionc->currency_abbreviation ?? '' }}<b></span>
                            </div>

            </div>
        </div>
            {{-- PORT-ERA ADDITION (user decision 2026-11-18): the payment's stored rate, refilled when the currency
                 changes, editable; 1 and read-only for the base currency (App\Support\PaymentRate) --}}
            <div class="col-md-4 normal-only">
                        <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Exchange Rate</b></span>
                            </div>
                            <input type="text" class="form-control autonumericexchangerate" id="exchangerate" name="exchangerate" aria-label="Exchange Rate" autocomplete="off" value="1" readonly required>
                            <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                            </div>
                        </div>
                        <small class="text-muted exchangerate_hint"></small>
            </div>



                </div>





        <br>


        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="saveedittransaction" name="saveedittransaction" value="1" style="float:right">Save</button>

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




  $(".party,.bank_account").selectize();

  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());

   $('#chequedate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};




  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};


  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
      minimumValue: 0,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);

  @include('pages.partials.payment-rate-js')
  @include('pages.partials.fta-currency-js')



  $('.party').on('change', function() {

$('.bank_account').data('selectize').setValue('',true);

  var pid = $(this).val();


  if(pid == 0){

      // the Federal Tax Authority: AED by default, the currency can be changed (pages.partials.fta-currency-js)
      showFtaCurrency(true);
      setPaymentCurrency(1);

    }else{

      showFtaCurrency(false);

      $.ajax({

      url:"{{ url('/ajax/ajaxgetpartybal') }}",
      method:"get",
      data:{id:pid},
      success:function(data){
      $("#partynamepartybalance").html("<h4><b>"+data[0]+"</b></h4>");
      $(".currency_abbpartybalance").html("<b>"+data[4]+"</b>");

      AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
      AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);



      // the stored currency (set below on load) keeps the stored rate; another one takes today's
      var previousCurrency = $('#currency').val();
      $('#currency').val(data[3]);
      $('#currencyabb').val(data[4]);
      $(".currency_abbchange").html("<b>"+data[4]+"</b>");
      refreshPaymentRate(previousCurrency, data[4]);



      },dataType:"json"

      })

    }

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
                                if (isFtaParty()) {
                                  // the Federal Tax Authority: the payment follows the currency of the bank used
                                  setPaymentCurrency(data['currency']);
                                } else {
                                swal("Please try again !", "Wrong Bank Selected", "error");
                                $('.bank_account').data('selectize').setValue('',true);
                                }
                              }


                            }

                      });



});


  $('#method').on('change click', function() {
        if($(this).val() == 4 || $(this).val() == 6){
            $('#chequedate,#chequenumber').attr("readonly",false);
        }else{
            $('#chequedate,#chequenumber').attr("readonly","readonly");
            $('#chequedate,#chequenumber').val("");

        }
  });


  $('#transactionnumber').val({{ (int) $rowedittransactionc->id }})
 $('#transactionrefnumber').val({!! json_encode((string) $rowedittransactionc->transactionrefnumber) !!})
  $('#type').val({{ (int) $rowedittransactionc->type }})
  $('#method').val({{ (int) $rowedittransactionc->method }})
  $('#date').val("{{ date('d/m/Y', strtotime($rowedittransactionc->date)) }} ");
  $('.party').data('selectize').setValue({{ (int) $rowedittransactionc->party }} );
  @if ((int) $rowedittransactionc->party === 0)
  // the Federal Tax Authority: the stored currency (the rate is set from the stored one below)
  setPaymentCurrency({{ (int) $rowedittransactionc->currency }});
  @else
  $('#currency').val({{ (int) $rowedittransactionc->currency }} );
  @endif
  $('#memo').val({!! json_encode((string) $rowedittransactionc->memo) !!});

  if($('#method').val() == 4 || $('#method').val() == 6){
    $('#chequedate,#chequenumber').attr("readonly",false);
  }else{
    $('#chequedate,#chequenumber').attr("readonly",true);
  }

  $('#chequenumber').val({!! json_encode((string) $rowedittransactionc->chequenumber) !!});

  var chequedate = "{{ $rowedittransactionc->chequedate }}";

  if(chequedate != "1970-01-01"){
    $('#chequedate').val("{{ date('d/m/Y', strtotime((string) $rowedittransactionc->chequedate)) }} ");

  }




  $('.bank_account').data('selectize').setValue({{ (int) $rowedittransactionc->bank_account }} );
  AutoNumeric.getAutoNumericElement('#amount').set({{ (float) $rowedittransactionc->amount }} );
  // PORT-ERA ADDITION: the stored rate (today's for a payment saved without one); 1 read-only for the base currency
  AutoNumeric.getAutoNumericElement('#exchangerate').set({{ $paymentRate }});
  @if (\App\Support\PaymentRate::isBase($rowedittransactionc->currency))
  $('#exchangerate').prop('readonly', true);
  @else
  $('#exchangerate').prop('readonly', false);
  $('.exchangerate_hint').text(baseCurrencyAbb + ' per 1 ' + @json((string) ($rowcurrencyeditransactionc->currency_abbreviation ?? '')));
  @endif







  @include('pages.partials.currency-transaction-kind-js')

});
</script>
@endpush
