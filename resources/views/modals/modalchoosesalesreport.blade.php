{{-- Port of modals/modalchoosesalesreport.php (no POST handler: links to the sales report pages) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="choosesalesreportmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-cash-register fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>

      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Choose Sales Report</b></h3>
        <br><br>
        <div class="row">
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbybranch') }}">Sales Report By Branch</a>
          </div>
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbysalesman') }}">Sales Report By Salesman</a>
          </div>
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbyparty') }}">Sales Report By Party</a>
          </div>

          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%;" href="{{ url('/salesreportbyitem') }}">Sales Report By Item</a>
          </div>

          </div>


      </div>
      <div class="modal-footer">


      </div>
    </div>
  </div>
  </div>
  </form>
