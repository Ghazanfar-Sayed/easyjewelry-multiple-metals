{{-- Port of modals/modaladduser.php (POST handler: Modals\ModaladduserController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaladduser') }}">
@csrf
<div class="modal fade" id="addusermodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-user fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add User</b></h3>

      <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="usernameadduser" id="username"   autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                  </div>
          </div>

          <label>Email</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="email" class="form-control" name="useremailadduser" id="useremail" style="text-transform: lowercase;" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
                  </div>
          </div>

           <label>Password</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="passwordadduser" id="passwordadduser" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-lock" style="color:black"></i></span>
                  </div>
          </div>



          <button type="button" class="btn btn-warning" id="generatepasswordadduser" data-size="{{ max(12, \App\Support\PasswordPolicy::setting('password_min_length')) }}" data-character-set="a-z,A-Z,0-9,#" style="float:right" >Generate Password</button>

        <br>
        <br>

          <div class="row">
              <div class="col-md-6">

                        <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                          <div class="input-group">
                            <select  class="form-control branchadduser"  name="branchadduser" id="branchadduser" autocomplete="off"   required>
                              <option value="" disabled selected>Select Branch</option>
                              @if ($sessionbranchid == 0)
                                {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
                                <option value="0">All</option>
                              @else
                                <option value="{{ $sessionbranchid }}" selected>{{ fetchbranchname($sessionbranchid) }}</option>
                              @endif

                                </select>
                            <div class="input-group-append">
                              <span class="input-group-text"><i class="fas fa-store-alt" style="color:black"></i></span>
                            </div>
                    </div>


              </div>

              <div class="col-md-6">

                  <label>Role</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                          <div class="input-group">
                            <select  class="form-control roleadduser"  name="roleadduser" id="roleadduser" autocomplete="off" required>
                            <option value="" disabled selected>Select Role</option>
                            {!! \App\Models\Role::selectOptions() !!}
                                </select>
                            <div class="input-group-append">
                              <span class="input-group-text"><i class="fas fa-store-alt" style="color:black"></i></span>
                            </div>
                    </div>

              </div>
          </div>



      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveadduser" name="saveadduser" value="saveadduser" disabled>Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
      $(document).ready(function() {



      function randString(){
        var dataSet = $('#generatepasswordadduser').attr('data-character-set').split(',');
        var possible = '';
        if($.inArray('a-z', dataSet) >= 0){
          possible += 'abcdefghijklmnopqrstuvwxyz';
        }
        if($.inArray('A-Z', dataSet) >= 0){
          possible += 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        }
        if($.inArray('0-9', dataSet) >= 0){
          possible += '0123456789';
        }
        if($.inArray('#', dataSet) >= 0){
          possible += '![]{}()%&*$#^<>~@|';
        }
        // FTA plan F18: one of each kind, so the password policy accepts it
        var text = '';
        do {
          text = '';
          for(var i=0; i < $('#generatepasswordadduser').attr('data-size'); i++) {
            text += possible.charAt(Math.floor(Math.random() * possible.length));
          }
        } while (!(/[a-z]/.test(text) && /[A-Z]/.test(text) && /[0-9]/.test(text) && /[^A-Za-z0-9]/.test(text)));

        return text;

      }

      $('#generatepasswordadduser').on('click', function() {
        var password = randString();
        $('#passwordadduser').val(password);
        $('#saveadduser').attr("disabled",false);
      });


});
  </script>

