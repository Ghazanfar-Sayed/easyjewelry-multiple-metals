{{-- Port of viewtransactionc.php --}}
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
            <h1>Currency Transactions</h1>
          </div>
          @if ($role == 1)
          <div class="col-sm-6 text-right">
            <a class="btn btn-info" href="{{ url('/transactioncurrencyaudit') }}?transaction={{ (int) request()->query('id') }}"><i class="fas fa-history"></i> Audit Log</a>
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

                <h3 class="card-title">View Transaction</h3>

                </div>

                <div class="col-md-8"></div>

                <div class="col-md-2">
                <h3 class="card-title" style="float:right"><b><span class="branchnameedittransactionc">{{ fetchbranchname($branch) }}</span></b></h3>
                <input style="display:none" name="edittransactioncbranch" value="{{ $branch }}"/>
                </div>

                </div>

            </div>

        <div class="card-body">

        @if (\App\Support\CurrencyTransactionKind::isP2p($rowedittransactionc))
        {{-- PORT-ERA ADDITION: a P2P (App\Support\CurrencyTransactionKind): From Party -> To Party, no Type / Method / Bank --}}
        @php([$p2pFrom, $p2pTo] = \App\Support\CurrencyTransactionKind::partiesOf($rowedittransactionc))
        <div class="callout callout-info">
            <h5><b>P2P (Party to Party)</b></h5>
            <p class="mb-1"><b>From Party</b>: {{ fetchpartyname($p2pFrom) }} &nbsp;→&nbsp; <b>To Party</b>: {{ fetchpartyname($p2pTo) }}</p>
            <p class="mb-0"><b>Amount</b>: {{ number_format((float) $rowedittransactionc->amount, (int) $amount_accuracy) }} {{ fetchcurrencyabb($rowedittransactionc->currency) }}
                &nbsp;|&nbsp; <b>To Amount</b>: {{ number_format(\App\Support\CurrencyTransactionKind::toAmountOf($rowedittransactionc), (int) $amount_accuracy) }} {{ fetchcurrencyabb(\App\Support\CurrencyTransactionKind::partyCurrency($p2pTo)) }}</p>
        </div>
        @endif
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
            <label id="partylabel">Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" >
                  <select  class="form-control party" name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}<option value="0">Federal Tax Authority</option></select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
            </div>

            <div class="col-md-4">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency">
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

        <div class="row normal-only">
            <div class="col-md-6">
            <div class="input-group mb-3">

                        <div class="input-group-prepend" >
                            <span class="input-group-text" ><b>Cheque Date</b></span>
                        </div>
                        <input type="text" class="form-control chequedate" id="chequedate" name="chequedate" aria-label="Cheque Date" autocomplete="off" readonly>

                        </div>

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
            {{-- PORT-ERA ADDITION (user decision 2026-11-18): the rate the payment was made at (App\Support\PaymentRate) --}}
            <div class="col-md-4 normal-only">
                        <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Exchange Rate</b></span>
                            </div>
                            <input type="text" class="form-control" id="exchangerate" aria-label="Exchange Rate" value="{{ $paymentRate }}" readonly>
                            <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                            </div>
                        </div>
                        @if (! \App\Support\PaymentRate::isBase($rowedittransactionc->currency))
                        <small class="text-muted">{{ fetchcurrencyabb(1) }} per 1 {{ $rowcurrencyeditransactionc->currency_abbreviation ?? '' }}{{ $rowedittransactionc->exchangerate === null ? ' (today\'s rate: saved before the rate was kept)' : '' }}</small>
                        @endif
            </div>



                </div>





        <br>


        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="button" class="btn btn-danger btn-flat" onclick="window.history.go(-1); return false;"   style="float:left">Back</button>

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



  $('.party').on('change', function() {

$('.bank_account').data('selectize').setValue('',true);

  var pid = $(this).val();

  // PORT-ERA ADDITION: the Federal Tax Authority (party 0, a VAT payment / refund) has no party balance and its
  // payment is in the currency of the bank used (decision 2026-11-18), set below from the stored row
  if (String(pid) === '0') {
    return;
  }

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



            },dataType:"json"

      })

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
  $('#currency').val({{ (int) $rowedittransactionc->currency }} );
  @if ((int) $rowedittransactionc->party === 0)
  $('#currencyabb').val(@json((string) fetchcurrencyabb($rowedittransactionc->currency)));
  $(".currency_abbchange").html("<b>" + @json(e((string) fetchcurrencyabb($rowedittransactionc->currency))) + "</b>");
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







  @if (\App\Support\CurrencyTransactionKind::isP2p($rowedittransactionc))
  // PORT-ERA ADDITION: a P2P has no Type / Method / cheque / Bank / Exchange Rate (App\Support\CurrencyTransactionKind)
  $('.normal-only').hide();
  $('#partylabel').text('From Party');
  @endif

});
</script>
@endpush
