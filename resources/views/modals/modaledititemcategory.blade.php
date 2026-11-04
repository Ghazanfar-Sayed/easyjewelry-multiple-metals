{{-- Edit Item Category modal (new, no legacy file; POST handler: Modals\ModaledititemcategoryController) --}}
<form method="post" action="{{ url('/modals/modaledititemcategory') }}">
@csrf
<x-edit-guard doc="item_category" modal />
<div class="modal fade" id="edititemcategorymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Edit Category</b></h3>

        <div class="row">

        <div class="col-md-12">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameedititemcategory" id="nameedititemcategory" maxlength="100" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        </div>

          <input name="edititemcategoryid" id="edititemcategoryid" value="" style="display:none">

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveedititemcategory" name="saveedititemcategory" value="saveedititemcategory">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
