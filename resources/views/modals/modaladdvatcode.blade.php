{{-- Add VAT Code modal (new, no legacy file; POST handler: Modals\ModaladdvatcodeController) --}}
<form method="post" action="{{ url('/modals/modaladdvatcode') }}">
@csrf
<div class="modal fade" id="addvatcodemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Add VAT Code</b></h3>

        <div class="row">

        <div class="col-md-3">

            <label>Code</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group mb-3">
                        <input type="text" class="form-control text-uppercase" name="codeaddvatcode" id="codeaddvatcode" maxlength="20" autocomplete="off" placeholder="SR" required>
                </div>

        </div>

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group mb-3">
                        <input type="text" class="form-control" name="nameaddvatcode" id="nameaddvatcode" maxlength="100" autocomplete="off" placeholder="Standard Rated" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-3">

            <label>Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group mb-3">
                        <input type="number" class="form-control" name="rateaddvatcode" id="rateaddvatcode" min="0" max="100" step="0.01" value="0" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text">%</span>
                        </div>
                </div>

        </div>

        </div>

        <p class="text-muted small mb-0">Above 0 = taxable: the items of this code are taxable, at 0 they are not.</p>

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddvatcode" name="saveaddvatcode" value="saveaddvatcode">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
