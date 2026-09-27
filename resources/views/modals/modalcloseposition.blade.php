{{-- Port of modals/modalcloseposition.php (POST handler: Modals\ModalclosepositionController) --}}
<form type="action" method="post" action="{{ url('/modals/modalcloseposition') }}">
@csrf
<div class="modal fade" id="closepositionmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-chart-line fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Close Position</b></h3>

        <div class="row">

        <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="datecloseposition" id="datecloseposition"  autocomplete="off" placeholder="dd/mm/yyyy" required  >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>


      <div class="col-md-6">

            <label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                    <input type="text" class="form-control metalozratecloseposition" name="metalozratecloseposition" id="metalozratecloseposition" placeholder="Rate (Ounce)"   autocomplete="off" required>

                    <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                    </div>
                </div>

            </div>
        </div>
        </br>
        <div class="row">


        <div class="col-md-6">
               <label>Reference </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="referencecloseposition" id="referencecloseposition"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-6">
                <label>Quantity </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <input type="text" class="form-control" name="quantitycloseposition" id="quantitycloseposition"   autocomplete="off" required >
                            <div class="input-group-append">
                            <span class="input-group-text"><b>Ounce(s)</b></span>
                        </div>
                </div>
            </div>

          </div>

          <input name="positionidcloseposition" id="positionidcloseposition" value="" style="display:none">


</br>



</div>

      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="savecloseposition" name="savecloseposition" value="savecloseposition">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

<script>
$(document).ready (function (){


  $('#datecloseposition').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());

   var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
   var amount_accuracy = {{ (int) $amount_accuracy }};



   const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple("#quantitycloseposition,#metalozratecloseposition",null, autonumericexchangerate);

  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple("#totalcloseposition",null, autonumericamount);

  $(".partycloseposition").selectize();







});
</script>
