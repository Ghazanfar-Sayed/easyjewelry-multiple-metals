{{-- Port of modals/modalcloseloan.php (POST handler: Modals\ModalcloseloanController) --}}
<style>
  .iti { width: 88%; }
</style>
<form type="action" method="post" id="addpartyform" action="{{ url('/modals/modalcloseloan') }}">
@csrf
<div class="modal fade" id="closeloanmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-cash-hand fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Close Loan</b></h3>


    <div class="row">

<div class="col-md-12">
        <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
                <input type="text" class="form-control" name="enddatecloseloan" id="enddatecloseloan"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>
        </div>
        </div>



        <input name="closeloanid" id="closeloanid" value="" style="display:none">




          </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="closeloan" name="closeloan" value="closeloan">Close</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
          $(document).ready (function (){

            var amount_accuracy = {{ (int) $amount_accuracy }};


            $('#enddatecloseloan').datepicker({
              todayBtn: "linked",
              autoclose: true,
              todayHighlight: true,
              format: 'dd/mm/yyyy',

          }).datepicker('setDate', new Date());



          const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple("#interestcloseloan",null, autonumericamount);








          });
  </script>
