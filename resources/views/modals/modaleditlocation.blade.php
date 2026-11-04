{{-- Port of modals/modaleditlocation.php (POST handler: Modals\ModaleditlocationController) --}}
<form type="action" method="post" action="{{ url('/modals/modaleditlocation') }}">
@csrf
<x-edit-guard doc="location" modal />
<div class="modal fade" id="editlocationmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-map-pin fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Location</b></h3>

        <div class="row">

        <div class="col-md-6">

            <label>Code</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="codeeditlocation" id="codeeditlocation"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>


        <div class="col-md-6">

                <label>Initial Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                            <input type="text" class="form-control" name="weighteditlocation" id="weighteditlocation"  autocomplete="off" required>
                            <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                            </div>
                    </div>

        </div>

        <div class="col-md-12">

        <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptioneditlocation" id="descriptioneditlocation"  autocomplete="off" style="height:100px" required></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
                </div>

      </div>
      </div>

      <input name="editlocationid" id="editlocationid" value="" style="display:none">











      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditlocation" name="saveeditlocation" value="saveeditlocation">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
$(document).ready (function (){





  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};




  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple("#weighteditlocation",null, autonumericweight);







});
</script>

