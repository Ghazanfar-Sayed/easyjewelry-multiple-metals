{{-- Port of modals/modaladdfield.php (POST handler: Modals\ModaladdfieldController) --}}
<form type="action" method="post" action="{{ url('/modals/modaladdfield') }}">
@csrf
<div class="modal fade" id="addfieldmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-folder fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add Field</b></h3>

        <div class="row">

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameaddfield" id="nameaddfield"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6">

            <label>Category</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                      <div class="input-group">

                      <select  class="form-control categoryaddfield" name="categoryaddfield" id="categoryaddfield"  autocomplete="off" required>
                          <option value=""  selected disabled>Select Category</option>
                          <option value="1">Set</option>
                          <option value="2">Necklace</option>
                          <option value="4">Bangle</option>
                          <option value="5">Pendant</option>
                          <option value="6">Earring</option>
                          <option value="7">Chain</option>
                          <option value="8">Ring</option>
                          <option value="9">Bracelet</option>




                      </select>

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-text-height" style="color:black"></i></span>
                        </div>
                </div>

      </div>
          </div>







      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddfield" name="saveaddfield" value="saveaddfield">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
