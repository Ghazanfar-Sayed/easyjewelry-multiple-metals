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

          {{-- added after the port (SalesAnalysisService), each shown to the roles that may open it --}}
          @if (\App\Support\LegacyAccess::allows('salesreportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbysupplier') }}">Sales Report By Supplier</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbypurity') }}">Sales Report By Purity</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbymonth') }}">Sales Report By Month</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbyitemsummary') }}">Sales Report Item Summary</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyparty'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbycustomertype') }}">Sales Report By Customer Type</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('profitandlosssheet'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportprofitbycustomer') }}">Profit By Customer</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('viewexpenses'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportexpensesbycustomer') }}">Expenses By Customer</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportfixinvoices') }}">Fix Invoices</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyitem'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportunfixinvoices') }}">Unfix Invoices</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('vatreport'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/vatreportzerorated') }}">Zero Rated Sales</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('vatreport'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/vatreportsales') }}">Tax Paid (VAT on Sales)</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyparty'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportover55000') }}">Over 55,000</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyparty'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportrepeatcustomers') }}">Repeat Customers</a>
          </div>
          @endif
          @if (\App\Support\LegacyAccess::allows('salesreportbyparty'))
          <div class="col-md-6">
            <br>
            <a type="button" class="btn btn-outline-danger" style="width:100%" href="{{ url('/salesreportbynationality') }}">Sales Report By Nationality</a>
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
