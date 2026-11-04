{{-- Edit Reminder (not in the legacy app; same fields as modaladdreminder, POST handler: Modals\ModaleditreminderController) --}}
<form type="action" method="post" action="{{ url('/modals/modaleditreminder') }}">
@csrf
<x-edit-guard doc="reminder" modal />
<div class="modal fade" id="editremindermodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-clock fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Reminder</b></h3>

        <div class="row">


         <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="dateeditreminder" id="dateeditreminder"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

                  <div class="col-md-6">


      <label>Memo</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="memoeditreminder" id="memoeditreminder"  autocomplete="off" maxlength="1000" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          </div>

      <input name="editreminderid" id="editreminderid" value="" style="display:none">

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditreminder" name="saveeditreminder" value="saveeditreminder">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>
$(document).ready (function (){

     $('#dateeditreminder').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   });



});
</script>
