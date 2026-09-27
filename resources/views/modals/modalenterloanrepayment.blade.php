{{-- Port of modals/modalenterloanrepayment.php (POST handler: Modals\ModalenterloanrepaymentController) --}}
@php
  // Legacy read $_GET['id'] of the page that included the modal (viewloanrepayments.php?id=).
  $id = request()->query('id', '');

  $rowloan = null;
  if ($id !== '' && $id !== null) {
    $rowloan = \Illuminate\Support\Facades\DB::table('tbl_loan')->where('id', (int) $id)->first();
  }

  // The legacy form posted to the page URL (with its ?id=); carry the query string to the handler.
  $enterloanrepaymentaction = url('/modals/modalenterloanrepayment').(request()->getQueryString() ? '?'.request()->getQueryString() : '');
@endphp
<style>
  .iti { width: 88%; }
</style>
<form type="action" method="post" id="addpartyform" action="{{ $enterloanrepaymentaction }}">
@csrf
<div class="modal fade" id="enterloanrepaymentmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-file-invoice-dollar fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Receive Loan Repayment</b></h3>


    <div class="row">

    <div class="col-md-4">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="loanrepaymentdate" id="loanrepaymentdate"  autocomplete="off" placeholder="dd/mm/yyyy" required  >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>


    <div class="col-md-4">

            <label>Method</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                    <select  class="form-control loanrepaymentmethod" name="loanrepaymentmethod" id="loanrepaymentmethod"  autocomplete="off" required>
                    <option value="" disabled selected>Select Method</option> <option value="1">Cash</option><option value="2">Credit/Debit Card</option><option value="3">Zelle</option><option value="4">Cheque</option><option value="5">Bank Wire</option>
                    </select>
                    <div class="input-group-append">
                        <span class="input-group-text"></span>
                    </div>
            </div>

            </div>


            <div class="col-md-4">

            <label>Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                    <select  class="form-control loanrepaymenttype" name="loanrepaymenttype" id="loanrepaymenttype"  autocomplete="off" required>
                    <option value="" disabled selected>Select Type</option> <option value="1">Loan</option><option value="2">Interest</option>
                    </select>
                    <div class="input-group-append">
                        <span class="input-group-text"></span>
                    </div>
            </div>

            </div>

            <div class="col-md-6">

                <label>Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control loanrepaymentbank" name="loanrepaymentbank" id="loanrepaymentbank"  autocomplete="off" required>
                        <option value="" disabled selected>Select Bank</option>
                        {!! fetchselectaccount(1, 1) !!}
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"></span>
                        </div>
                </div>

                </div>

                <div class="col-md-6">
            <label>Amount</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">
                    <input type="text"   class="form-control loanrepaymentamount" name="loanrepaymentamount" autocomplete="off" placeholder="Amount"  required>
                    <div class="input-group-append">
                        <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                    </div>
            </div>


        </div>








          </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="enterloanrepayment" name="enterloanrepayment" value="enterloanrepayment">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
          $(document).ready (function (){

            $('#loanrepaymentdate').datepicker({
              todayBtn: "linked",
              autoclose: true,
              todayHighlight: true,
              format: 'dd/mm/yyyy',

          }).datepicker('setDate', new Date());

          var amount_accuracy = {{ (int) $amount_accuracy }};


                const autonumericamount = {
                modifyValueOnWheel: false,
                unformatOnSubmit : true,
                decimalPlaces : amount_accuracy,
                };

                AutoNumeric.multiple(".loanrepaymentamount",null, autonumericamount);




          });
  </script>
