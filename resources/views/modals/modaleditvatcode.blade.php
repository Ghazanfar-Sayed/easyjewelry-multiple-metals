{{-- Edit VAT Code modal (new, no legacy file; POST handler: Modals\ModaleditvatcodeController) --}}
<form method="post" action="{{ url('/modals/modaleditvatcode') }}">
@csrf
<x-edit-guard doc="vat_code" modal />
<div class="modal fade" id="editvatcodemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">

    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-percent fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center" id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit VAT Code</b></h3>

        <div class="row">

        <div class="col-md-3">

            <label>Code</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group mb-3">
                        <input type="text" class="form-control text-uppercase" name="codeeditvatcode" id="codeeditvatcode" maxlength="20" autocomplete="off" required>
                </div>

        </div>

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group mb-3">
                        <input type="text" class="form-control" name="nameeditvatcode" id="nameeditvatcode" maxlength="100" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-3">

            <label>Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group mb-3">
                        <input type="number" class="form-control" name="rateeditvatcode" id="rateeditvatcode" min="0" max="100" step="0.01" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text">%</span>
                        </div>
                </div>

        </div>

        </div>

        <p class="text-muted small mb-0">Above 0 = taxable. Changing the rate between 0 and above 0 changes the taxable flag of every item with this code.</p>

          <input name="editvatcodeid" id="editvatcodeid" value="" style="display:none">

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditvatcode" name="saveeditvatcode" value="saveeditvatcode">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
