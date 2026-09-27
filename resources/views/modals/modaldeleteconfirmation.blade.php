{{-- Port of modals/modaldeleteconfirmation.php (no POST handler: the body is filled by page JS) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="deleteconfirmationmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-window-close fa-3x" style="color:white"></i>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">


      </div>
  </div>
  </div>
</div>
  </form>

