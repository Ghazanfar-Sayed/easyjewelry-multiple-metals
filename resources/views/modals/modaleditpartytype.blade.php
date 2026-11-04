{{-- Edit Party Type modal (new, no legacy file; POST handler: Modals\ModaleditpartytypeController).
     Filled by pages/viewpartytypes (ajaxedit type 40); a built-in type keeps its flags (checkboxes disabled). --}}
<form method="post" action="{{ url('/modals/modaleditpartytype') }}">
@csrf
<x-edit-guard doc="party_type" modal />
<div class="modal fade" id="editpartytypemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">

    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-people-arrows fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center" id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Party Type</b></h3>

        <div class="row">

        <div class="col-md-12">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameeditpartytype" id="nameeditpartytype" maxlength="100" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6" style="margin-top:15px">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" name="ispartnereditpartytype" id="ispartnereditpartytype" value="1">
              <label class="custom-control-label" for="ispartnereditpartytype">Partners &amp; Equities</label>
            </div>
            <small class="text-muted">Shown in the Partners &amp; Equities block of the balance sheet instead of Party Balances.</small>
        </div>

        <div class="col-md-6" style="margin-top:15px">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" name="notrneditpartytype" id="notrneditpartytype" value="1">
              <label class="custom-control-label" for="notrneditpartytype">No TRN</label>
            </div>
            <small class="text-muted">Like Retail: the TRN of these parties is cleared and locked.</small>
        </div>

        <div class="col-md-12 builtinpartytypenote" style="margin-top:10px;display:none">
            <small class="text-warning"><i class="fas fa-lock"></i> Built-in type: it can be renamed, its flags stay as they are.</small>
        </div>

        </div>

          <input name="editpartytypeid" id="editpartytypeid" value="" style="display:none">

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditpartytype" name="saveeditpartytype" value="saveeditpartytype">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
