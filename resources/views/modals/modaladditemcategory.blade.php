{{-- Add Item Category modal (new, no legacy file; POST handler: Modals\ModaladditemcategoryController) --}}
<form method="post" action="{{ url('/modals/modaladditemcategory') }}">
@csrf
<div class="modal fade" id="additemcategorymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">

    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-folder fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center" id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add Category</b></h3>

        <div class="row">

        <div class="col-md-12">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameadditemcategory" id="nameadditemcategory" maxlength="100" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        </div>

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveadditemcategory" name="saveadditemcategory" value="saveadditemcategory">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
