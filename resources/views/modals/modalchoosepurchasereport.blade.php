{{-- Port of modals/modalchoosepurchasereport.php (no POST handler: links to the purchase report pages) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="choosepurchasereportmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-shopping-basket fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>

      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Choose Purchase Report</b></h3>
        <br><br>
        <div class="row">
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbybranch') }}">Purchase Report By Branch</a>
          </div>
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbypurchaser') }}">Purchase Report By Purchaser</a>
          </div>
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbyparty') }}">Purchase Report By Party</a>
          </div>

          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%;" href="{{ url('/purchasereportbyitem') }}">Purchase Report By Item</a>
          </div>

          {{-- added after the port (PurchaseAnalysisService), each shown to the roles that may open it --}}
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbysupplier') }}">Purchase Report By Supplier</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbypurity') }}">Purchase Report By Purity</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbymonth') }}">Purchase Report By Month</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbyitemsummary') }}">Purchase Report Item Summary</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyparty'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportbysuppliertype') }}">Purchase Report By Supplier Type</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportfixbills') }}">Fix Bills</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportunfixbills') }}">Unfix Bills</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportfixbarcodes') }}">Fix Barcodes</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('purchasereportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportunfixbarcodes') }}">Unfix Barcodes</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('viewexpenses'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportexpensesbysupplier') }}">Expenses By Supplier</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('branch'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/purchasereportstockbysupplier') }}">Stock By Supplier</a>
          </div>
          @endif
          </div>


      </div>
      <div class="modal-footer">


      </div>
    </div>
  </div>
  </div>
  </form>
