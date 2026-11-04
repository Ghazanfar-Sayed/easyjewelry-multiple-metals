{{-- Edit Salesman (new, no legacy file; POST handler: Modals\ModaleditsalesmanController) — modaledituser.php without role, with status --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaleditsalesman') }}">
@csrf
<x-edit-guard doc="salesman" modal />
<div class="modal fade" id="editsalesmanmodal" tabindex="-1" role="dialog" aria-labelledby="editsalesmanlabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-user-tie fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center" id="editsalesmanlabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
      <h3 style="text-align:center"><b>Edit Salesman</b></h3>

      <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="nameeditsalesman" id="nameeditsalesman" maxlength="100" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                  </div>
          </div>

          <label>Email</label>
                <div class="input-group">
                  <input type="email" class="form-control" name="emaileditsalesman" id="emaileditsalesman" maxlength="100" placeholder="Optional" style="text-transform: lowercase;" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
                  </div>
          </div>
      <input name="editsalesmanid" id="editsalesmanid" value="" style="display:none">

      <div class="row">
              <div class="col-md-6">

                        <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                          <div class="input-group">
                            <select  class="form-control brancheditsalesman"  name="brancheditsalesman" id="brancheditsalesman" autocomplete="off"   required>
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

                  <label>Status</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                          <div class="input-group">
                            <select  class="form-control activeeditsalesman"  name="activeeditsalesman" id="activeeditsalesman" autocomplete="off" required>
                              <option value="1">Active</option>
                              <option value="0">Inactive</option>
                                </select>
                            <div class="input-group-append">
                              <span class="input-group-text"><i class="fas fa-toggle-on" style="color:black"></i></span>
                            </div>
                    </div>

              </div>
          </div>





      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditsalesman" name="saveeditsalesman" value="saveeditsalesman" >Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
