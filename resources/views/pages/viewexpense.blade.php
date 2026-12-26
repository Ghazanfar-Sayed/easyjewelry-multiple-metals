{{-- Port of viewexpense.php --}}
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
            <h1>Cheques</h1>
          </div>
          <div class="col-sm-6 text-right">
            {{-- E-invoicing register (B2): Draft / Due in N days / OVERDUE / Posted badge and the Post button --}}
            @if ($roweditexpense)
              @include('partials.einvoice-status', ['type' => 'expense', 'row' => $roweditexpense])
            @endif
            @if ($roweditexpense && \App\Support\MoneyVoucher::canPrint('cheque.print', $roweditexpense->creator))
            <a class="btn btn-success" href="{{ url('/chequeprint?id='.(int) $id) }}" target="_blank"><i class="fas fa-print"></i> Print</a>
            @endif
            @if ($role == 1)
            <a class="btn btn-info" href="{{ url('/chequeaudit') }}?cheque={{ (int) $id }}"><i class="fas fa-history"></i> Audit Log</a>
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

            @include('partials.cheque-payment-mode', ['paymentmode' => $roweditexpense->payment_mode ?? null])

            </div>

            <div class="col-md-2">

            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-3">
            <label>Voucher #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="expensenumber" id="expensenumber"  value="" autocomplete="off" readonly>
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

          @include('partials.cheque-number', ['chequenumber' => $roweditexpense->chequenumber ?? '', 'chequedate' => $roweditexpense->chequedate ?? null])





          </div>


        <br>

        <div class="row">

        <div class="col-md-4">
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




            @include('partials.cheque-paid-from', ['partyname' => $namedParty, 'addaccount' => false])

              <div style="display:none">

                    <div class="row">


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
        <table id="table" class="table table-bordered">
          <thead>
          <th width="60%">Account / party</th>
            <th width="20%">Memo</th>
            <th>Amount</th>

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
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}</b></span>
                            </div>
                    </div>




<label><b>VAT</b></label>


                    <div class="input-group">

                                                  <input type="text" class="form-control autonumericamount vat" id="vat" name="vat" autocomplete="off" readonly>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}</b></span>
                            </div>
                    </div>

                    <label><b>Total</b></label>

                <div class="input-group">

                                                  <input type="text" class="form-control autonumericamount total" id="total" name="total" autocomplete="off" readonly required>
                                                  <div class="input-group-append">
                                                      <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb($roweditexpense->currency ?? 0) }}</b></span>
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




  $(".expense_account,.bank_account").selectize();

@include('partials.cheque-payment-js')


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


  // the accounts and parties of a new line
  var lineOptions = {{ \Illuminate\Support\Js::from(\App\Support\ChequePayment::lineOptions($branch, $currency)) }};
  var count = 0;
   $(document).on('click','.btnadd', function(){


            count ++;

            var html='';
            html+='<tbody>';

            html+='<tr>';

            html+='<td><select class="form-control pto pto'+count+'" id="'+count+'" name="bank_account[]"   style="width:100%" required><option value="" disabled selected>Select account or party</option>'+lineOptions+'</select></td>';
            html+='<td><input type="text"  class="form-control  memoi memoi'+count+'" name="memoi[]" autocomplete="off" placeholder="Memo"></td>';

            html+='<td><input type="text"  class="form-control amount amount'+count+' autonumericrowamount'+count+'" name="amount[]" autocomplete="off" placeholder="Amount"></td>';

            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%"><i class="fas fa-trash"></i></a></td>';

            html+='</tr>';



            html+='</tbody>';

            $('#table').append(html);

            AutoNumeric.multiple(".autonumericrowamount"+count,null, autonumericamount);

            $('.pto'+count).selectize();


  });

    $('#taxtype').val({{ $roweditexpense->taxtype ?? '' }});

    $('#expensenumber').val({{ $roweditexpense->id ?? '' }});
    $('#date').val("{{ date('d/m/Y', strtotime((string) ($roweditexpense->date ?? '')) ?: 0) }} ");

    $('#expense_account').data('selectize').setValue("{{ $roweditexpense ? \App\Support\ChequePayment::value($roweditexpense->expense_account, $roweditexpense->party) : '' }}" ,1);

    $('#memo').val("{!! addslashes((string) ($roweditexpense->memo ?? '')) !!} ");

    AutoNumeric.getAutoNumericElement('.subtotal').set({{ (float) ($roweditexpense->subtotal ?? 0) }});
    AutoNumeric.getAutoNumericElement('.vat').set({{ (float) ($roweditexpense->vat ?? 0) }});
    AutoNumeric.getAutoNumericElement('.total').set({{ (float) ($roweditexpense->total ?? 0) }});

    var editcount = 0;

@foreach ($expensedetails as $rowitexpensedetails)

    $('.btnadd').click();
    editcount++;

    $('.pto'+editcount).data('selectize').setValue("{{ \App\Support\ChequePayment::value($rowitexpensedetails->bank_account, $rowitexpensedetails->line_party) }}" ,1);

    $('.memoi'+editcount).val("{!! addslashes((string) $rowitexpensedetails->memo) !!}");


    AutoNumeric.getAutoNumericElement('.autonumericrowamount'+editcount+'.amount').set({{ (float) $rowitexpensedetails->subtotal }});




@endforeach

    cpApply();
    cpMarkLines();





});
</script>
@endpush
