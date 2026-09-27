{{-- Port of modals/modaladdschemepayment.php (POST handler: Modals\ModaladdschemepaymentController) --}}
@php
  // Legacy read $_GET['id'|'party'|'participant'] of the page that included the modal
  // (schemeparticipantdetail.php?id=&party=&participant=).
  $id = request()->query('id', '');
  $party = request()->query('party', '');
  $participant = request()->query('participant', '');

  $rowscheme = null;
  $schemeBranch = 0;
  if ($id !== '' && $id !== null) {
    $rowscheme = \Illuminate\Support\Facades\DB::table('tbl_scheme')->where('id', (int) $id)->first();
    if ($rowscheme) {
      $schemeBranch = $rowscheme->branch;
    }
  }

  $readonlyschemepaymentdate = "";
  if(\App\Support\Legacy::role() == 2){
    $readonlyschemepaymentdate = "readonly";
  }

  // The legacy form posted to the page URL (with its query string); carry it to the handler.
  $receivepaymentaction = url('/modals/modaladdschemepayment').(request()->getQueryString() ? '?'.request()->getQueryString() : '');
@endphp
<style>
  .iti { width: 88%; }
</style>
<form type="action" method="post" id="addpartyform" action="{{ $receivepaymentaction }}">
@csrf
<div class="modal fade" id="receivepaymentmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-money-check fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Receive Payment</b></h3>


    <div class="row">

    <div class="col-md-4">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="datereceivepayment" id="datereceivepayment"  autocomplete="off" placeholder="dd/mm/yyyy" required {{ $readonlyschemepaymentdate }} >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>


    <div class="col-md-4">

            <label>Method</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                    <select  class="form-control methodreceivepayment" name="methodreceivepayment" id="methodreceivepayment"  autocomplete="off" required>
                    <option value="" disabled selected>Select Method</option> <option value="1">Cash</option><option value="2">Credit/Debit Card</option><option value="3">Zelle</option><option value="4">Cheque</option><option value="5">Bank Wire</option>
                    </select>
                    <div class="input-group-append">
                        <span class="input-group-text"></span>
                    </div>
            </div>

            </div>

            <div class="col-md-4">

                <label>Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control bankreceivepayment" name="bankreceivepayment" id="bankreceivepayment"  autocomplete="off" required>
                        <option value="" disabled selected>Select Bank</option>
                        {!! fetchselectaccount($schemeBranch, 1) !!}
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"></span>
                        </div>
                </div>

                </div>








          </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="receivepayment" name="receivepayment" value="receivepayment">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
          $(document).ready (function (){

            $('#datereceivepayment').datepicker({
              todayBtn: "linked",
              autoclose: true,
              todayHighlight: true,
              format: 'dd/mm/yyyy',

          }).datepicker('setDate', new Date());




          });
  </script>
