{{-- Add Metal Type modal (new, no legacy file; POST handler: Modals\ModaladdmetaltypeController) --}}
<form method="post" action="{{ url('/modals/modaladdmetaltype') }}">
@csrf
<div class="modal fade" id="addmetaltypemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Add Metal Type</b></h3>

        <div class="row">

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameaddmetaltype" id="nameaddmetaltype" maxlength="100" autocomplete="off" placeholder="e.g. Silver" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6">

            <label>Rate (AED per pure gram)</label>
                      <div class="input-group">
                        <input type="number" class="form-control" name="rateaddmetaltype" id="rateaddmetaltype" min="0" step="any" autocomplete="off" placeholder="0">
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-tag" style="color:black"></i></span>
                        </div>
                </div>
                {{-- App\Support\Metal: Gold is priced by the karat rates, every other metal by this rate --}}
                <small class="text-muted">A Fix invoice, bill or return prices this metal's lines at pure weight &times; this rate. Gold uses the karat rates.</small>

        </div>

        </div>

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddmetaltype" name="saveaddmetaltype" value="saveaddmetaltype">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
