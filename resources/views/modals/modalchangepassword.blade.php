{{-- Port of modals/modalchangepassword.php (POST handler: Modals\ModalchangepasswordController) --}}
<form type="action" method="post" action="{{ url('/modals/modalchangepassword') }}">
@csrf
<div class="modal fade" id="changepasswordmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-user-cog fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
           <div class="form-group">

                 <label for="exampleInputPassword1">Current Password<font color="red"> --></font></label>
                    <input type="password" class="form-control"  name="txtoldpass" required>
                  </div>

                  <div class="form-group">
                    <label for="exampleInputPassword1">New Password<font color="red"> --></font></label>
                    <input type="password" class="form-control" name="txtnewpass" autocomplete="new-password" required>
                    <small class="form-text text-muted">{{ \App\Support\PasswordPolicy::describe() }}</small>
                  </div>

                  <div class="form-group">
                    <label for="exampleInputPassword1">Confirm new password<font color="red"> --></font></label>
                    <input type="password" class="form-control"  name="txtconfpass" required>
                  </div>





      </div>
      <div class="modal-footer">
        <button type="submit" class="btn btn-success btn-lg" style="float: right" name="btnupdatepassword">Update</button>
      </div>
    </div>
  </div>
  </div>
  </form>
