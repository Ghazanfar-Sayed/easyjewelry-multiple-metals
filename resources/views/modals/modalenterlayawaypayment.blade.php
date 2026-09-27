{{-- Port of modals/modalenterlayawaypayment.php (POST handler: Modals\ModalenterlayawaypaymentController) --}}
@php
  // Legacy read $_GET['id'] of the page that included the modal (viewlayawaypayments.php?id=).
  $id = request()->query('id', '');

  $rowlayaway = null;
  $layawayBranch = 0;
  if ($id !== '' && $id !== null) {
    $rowlayaway = \Illuminate\Support\Facades\DB::table('tbl_layaway')->where('id', (int) $id)->first();
    if ($rowlayaway) {
      $layawayBranch = $rowlayaway->branch;
    }
  }

  $readonlylayawaypaymentdate = "";
  if(\App\Support\Legacy::role() == 2){
    $readonlylayawaypaymentdate = "readonly";
  }

  // The legacy form posted to the page URL (with its ?id=); carry the query string to the handler.
  $enterlayawaypaymentaction = url('/modals/modalenterlayawaypayment').(request()->getQueryString() ? '?'.request()->getQueryString() : '');
@endphp
<style>
  .iti { width: 88%; }
</style>
<form type="action" method="post" id="addpartyform" action="{{ $enterlayawaypaymentaction }}">
@csrf
<div class="modal fade" id="enterlayawaypaymentmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-bookmark fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Receive Layaway Payment</b></h3>


    <div class="row">

    <div class="col-md-3">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="layawaypaymentdate" id="layawaypaymentdate"  autocomplete="off" placeholder="dd/mm/yyyy" required {{ $readonlylayawaypaymentdate }} >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>


    <div class="col-md-3">

            <label>Method</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                    <select  class="form-control layawaypaymentmethod" name="layawaypaymentmethod" id="layawaypaymentmethod"  autocomplete="off" required>
                    <option value="" disabled selected>Select Method</option> <option value="1">Cash</option><option value="2">Credit/Debit Card</option><option value="3">Zelle</option><option value="4">Cheque</option><option value="5">Bank Wire</option>
                    </select>
                    <div class="input-group-append">
                        <span class="input-group-text"></span>
                    </div>
            </div>

            </div>

            <div class="col-md-3">

                <label>Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control layawaypaymentbank" name="layawaypaymentbank" id="layawaypaymentbank"  autocomplete="off" required>
                        <option value="" disabled selected>Select Bank</option>
                        {!! fetchselectaccount($layawayBranch, 1) !!}
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"></span>
                        </div>
                </div>

                </div>

                <div class="col-md-3">
            <label>Amount</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">
                    <input type="text"   class="form-control layawaypaymentamount" name="layawaypaymentamount" autocomplete="off" placeholder="Amount"  required>
                    <div class="input-group-append">
                        <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                    </div>
            </div>


        </div>








          </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="enterlayawaypayment" name="enterlayawaypayment" value="enterlayawaypayment">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
          $(document).ready (function (){

            $('#layawaypaymentdate').datepicker({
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

                AutoNumeric.multiple(".layawaypaymentamount",null, autonumericamount);




          });
  </script>
