{{-- Port of modals/modaleditcurrency.php (POST handler: Modals\ModaleditcurrencyController) --}}
<form type="action" method="post" action="{{ url('/modals/modaleditcurrency') }}">
@csrf
<x-edit-guard doc="currency" modal />
<div class="modal fade" id="editcurrencymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-money-check-alt fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
      <h3 style="text-align:center"><b>Edit Currency</b></h3>

    <div class="row">

    <div class="col-md-6">
      <label>Currency Abbreviataion</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="currencyabbedit" id="currencyabbedit"  style="text-transform: capitalize;"  autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-coins" style="color:black"></i></span>
                  </div>
          </div>
    </div>

    <div class="col-md-6">
          <label>Exchange Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="exchangerateedit" id="exchangerateedit"  autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
          </div>




      <input name="editcurrencyid" id="editcurrencyid" value="" style="display:none">



      </div>
      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditcurrency" name="saveeditcurrency" value="saveeditcurrency" >Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
