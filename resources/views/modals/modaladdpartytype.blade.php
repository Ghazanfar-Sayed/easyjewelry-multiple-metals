{{-- Add Party Type modal (new, no legacy file; POST handler: Modals\ModaladdpartytypeController) --}}
<form method="post" action="{{ url('/modals/modaladdpartytype') }}">
@csrf
<div class="modal fade" id="addpartytypemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Add Party Type</b></h3>

        <div class="row">

        <div class="col-md-12">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameaddpartytype" id="nameaddpartytype" maxlength="100" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6" style="margin-top:15px">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" name="ispartneraddpartytype" id="ispartneraddpartytype" value="1">
              <label class="custom-control-label" for="ispartneraddpartytype">Partners &amp; Equities</label>
            </div>
            <small class="text-muted">Shown in the Partners &amp; Equities block of the balance sheet instead of Party Balances.</small>
        </div>

        <div class="col-md-6" style="margin-top:15px">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" name="notrnaddpartytype" id="notrnaddpartytype" value="1">
              <label class="custom-control-label" for="notrnaddpartytype">No TRN</label>
            </div>
            <small class="text-muted">Like Retail: the TRN of these parties is cleared and locked.</small>
        </div>

        </div>

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddpartytype" name="saveaddpartytype" value="saveaddpartytype">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
