{{-- Edit Metal Type modal (new, no legacy file; POST handler: Modals\ModaleditmetaltypeController) --}}
<form method="post" action="{{ url('/modals/modaleditmetaltype') }}">
@csrf
<x-edit-guard doc="metal_type" modal />
<div class="modal fade" id="editmetaltypemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">

    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-coins fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center" id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Metal Type</b></h3>

        <div class="row">

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameeditmetaltype" id="nameeditmetaltype" maxlength="100" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6" id="rateeditmetaltypebox">

            <label>Rate (AED per pure gram)</label>
                      <div class="input-group">
                        <input type="number" class="form-control" name="rateeditmetaltype" id="rateeditmetaltype" min="0" step="any" autocomplete="off" placeholder="0">
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-tag" style="color:black"></i></span>
                        </div>
                </div>
                <small class="text-muted">A Fix invoice, bill or return prices this metal's lines at pure weight &times; this rate.</small>

        </div>

        <div class="col-md-6" id="goldeditmetaltypebox" style="display:none">
                <label>Rate</label>
                <p class="text-muted mb-0">Gold is priced by the karat rates (navbar).</p>
        </div>

        </div>

          <input name="editmetaltypeid" id="editmetaltypeid" value="" style="display:none">

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditmetaltype" name="saveeditmetaltype" value="saveeditmetaltype">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
