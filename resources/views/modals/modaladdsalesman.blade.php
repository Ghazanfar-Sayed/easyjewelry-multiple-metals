{{-- Add Salesman (new, no legacy file; POST handler: Modals\ModaladdsalesmanController) — modaladduser.php without role / password --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaladdsalesman') }}">
@csrf
<div class="modal fade" id="addsalesmanmodal" tabindex="-1" role="dialog" aria-labelledby="addsalesmanlabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-user-tie fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center" id="addsalesmanlabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add Salesman</b></h3>

      <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="nameaddsalesman" id="nameaddsalesman" maxlength="100" autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                  </div>
          </div>

          <label>Email</label>
                <div class="input-group">
                  <input type="email" class="form-control" name="emailaddsalesman" id="emailaddsalesman" maxlength="100" placeholder="Optional" style="text-transform: lowercase;" autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
                  </div>
          </div>

          <div class="row">
              <div class="col-md-6">

                        <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                          <div class="input-group">
                            <select  class="form-control branchaddsalesman"  name="branchaddsalesman" id="branchaddsalesman" autocomplete="off"   required>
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
          </div>



      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddsalesman" name="saveaddsalesman" value="saveaddsalesman">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
