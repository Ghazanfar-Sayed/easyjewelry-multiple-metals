{{-- Port of modals/modaledituser.php (POST handler: Modals\ModaledituserController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaledituser') }}">
@csrf
<x-edit-guard doc="user" modal />
<div class="modal fade" id="editusermodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-user fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
      <h3 style="text-align:center"><b>Edit User</b></h3>

      <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="usernameedituser" id="usernameedituser"  style="text-transform: capitalize;"  autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                  </div>
          </div>

          <label>Email</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="email" class="form-control" name="useremailedituser" id="useremailedituser" style="text-transform: lowercase;" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
                  </div>
          </div>
      <input name="edituserid" id="edituserid" value="" style="display:none">

      <div class="row">
              <div class="col-md-6">

                        <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                          <div class="input-group">
                            <select  class="form-control branchedituser"  name="branchedituser" id="branchedituser" autocomplete="off"   required>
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
                            <select  class="form-control roleedituser"  name="roleedituser" id="roleedituser" autocomplete="off" required>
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

      <button type="submit" class="btn btn-success btn-flat" id="saveedituser" name="saveedituser" value="saveedituser" >Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>




