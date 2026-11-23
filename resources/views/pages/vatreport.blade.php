{{-- Port of vatreport.php --}}
@extends('layouts.app')

@push('head')
  <style>
    #table.larger-table th,
    #table.larger-table td {
      font-size: 1.15rem;
      padding: 12px 15px;
      vertical-align: middle;
    }
    #table.larger-table th {
      font-size: 1.25rem;
    }
  </style>
@endpush

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1 style="font-weight: 800; font-size: 2.5rem; color: #4e73df; text-shadow: 1px 1px 2px rgba(0,0,0,0.1);">Report</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">

      <div class="card">
        <div class="card-header">
          <h3 class="card-title" style="font-weight: 700; font-size: 1.5rem; color: #1cc88a;"><i class="fas fa-file-invoice mr-2"></i>VAT Report</h3>
        </div>
        <div class="card-body">

        <div class="row mb-4">
          <div class="col-md-12 text-center">
            {{-- the legacy four quarters by default; added after the port: the company's own VAT quarters or months (App\Support\VatPeriods) --}}
            @foreach ($quarters as $i => [$label, $from, $to])
            <button type="button" class="btn {{ ['btn-info', 'btn-success', 'btn-primary', 'btn-danger'][$i % 4] }} {{ count($quarters) > 4 ? '' : 'btn-lg' }} m-2 px-4 shadow-sm" onclick="setPresetDates('{{ $from }}', '{{ $to }}')">{{ $label }}</button>
            @endforeach
            @if (\App\Support\VatPeriods::canChange())
            <form method="post" action="{{ url('/vatreport') }}" class="form-inline justify-content-center mt-2">
              @csrf
              <label class="mr-2 text-muted" for="vat_period"><i class="fas fa-cog mr-1"></i> VAT Quarter</label>
              <select class="form-control form-control-sm mr-2" name="vat_period" id="vat_period">
                @foreach (\App\Support\VatPeriods::OPTIONS as $value => $option)
                <option value="{{ $value }}" @selected($value === \App\Support\VatPeriods::setting())>{{ $option }}</option>
                @endforeach
              </select>
              @foreach (array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled') as $name => $value)
              <input type="hidden" name="{{ $name }}" value="{{ $value }}">
              @endforeach
              <button type="submit" class="btn btn-sm btn-outline-secondary" name="savevatperiod" value="1">Save</button>
            </form>
            @endif
          </div>
        </div>

        <br>

        <div class="daterangefilter">
         <div class="row justify-content-center">

          <div class="col-md-3">
            <div class="input-group">
                <div class="input-group-prepend">
                      <span class="input-group-text"><b>From</b></span>
                  </div>
                    <input type="text" class="form-control"  id="fromdate" value="{{ $getfromdate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                    </div>
            </div>
          </div>

          <div class="col-md-3">
            <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                    </div>
                    <input type="text" class="form-control"  id="todate" value="{{ $gettodate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                    <div class="input-group-append">
                      <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                    </div>
            </div>
          </div>

          <div class="col-md-2">
            <select class="form-control" id="branch">
            @if ((int) $rowuser->branch == 0)
                {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
                <option value="0">All</option>
            @else
                <option value="{{ $rowuser->branch }}" selected>{{ fetchbranchname($rowuser->branch) }}</option>
            @endif
            </select>
          </div>

          <div class="col-md-1">
              <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
          </div>
          <div class="col-md-1">
              <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
          </div>

          </div>
          </div>

          <br><br>

        <div class="row justify-content-center">
          <div class="col-lg-12 col-md-12">
            <table class="table table-bordered larger-table" id="table" width="100%" >

                <thead>
                    <tr>
                        <th>Type</th>
                        <th>VAT Amount</th>
                        <th style="background-color: #e3f2fd; color: #0d6efd;">Net Amount</th>
                        <th style="background-color: #fff3cd; color: #856404;">Total Amount</th>
                        <th style="background-color: #d1e7dd; color: #0f5132;">SUBMITED</th>
                        <th>View</th>
                    </tr>
                </thead>

                <tbody>
                        {{-- Row 1: VAT on Sales --}}
                        <tr>
                        <td><a href="{{ url('/vatreportsales').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT on Sales</a></td>
                        <td>{{ number_format($sales_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($sales_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($sales_total_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=1') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 2: Zero Rated Sales --}}
                        <tr>
                        <td><a href="{{ url('/vatreportzerorated').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">Zero Rated Sales</a></td>
                        <td>0.00 <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($zero_sales_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($zero_sales_row_total, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=8') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 3: VAT on Sales Return --}}
                        <tr>
                        <td><a href="{{ url('/vatreportsalesreturns').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT on Sales Return</a></td>
                        <td>{{ number_format($sales_return_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($sales_return_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($sales_return_total_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=6') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 4: VAT on Purchase --}}
                        <tr>
                        <td><a href="{{ url('/vatreportpurchases').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT on Purchase</a></td>
                        <td>{{ number_format($purchase_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($purchase_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($purchase_total_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=2') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 5: VAT on Purchase Return --}}
                        <tr>
                        <td><a href="{{ url('/vatreportpurchasereturns').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT on Purchase Return</a></td>
                        <td>{{ number_format($purchase_return_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($purchase_return_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($purchase_return_total_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=7') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 6: VAT on Expense --}}
                        <tr>
                        <td><a href="{{ url('/vatreportexpenses').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT on Expense</a></td>
                        <td>{{ number_format($expense_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($expense_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($expense_total_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=3') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 7: VAT Paid --}}
                        <tr>
                        <td><a href="{{ url('/vatreportpaid').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT Paid</a></td>
                        <td>{{ number_format($vat_paid_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">-</td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">-</td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=4') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>

                        {{-- Row 8: VAT Received --}}
                        <tr>
                        <td><a href="{{ url('/vatreportreceived').'?'.http_build_query(array_filter(request()->only(['fromdate', 'todate', 'branch']), 'filled')) }}" title="Every document behind this line">VAT Received</a></td>
                        <td>{{ number_format($vat_received_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f4fcf4; font-weight: bold; color: #198754;">{{ number_format($vat_received_net_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #fffaf0; font-weight: bold; color: #b78103;">{{ number_format($vat_received_total_amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td style="background-color: #f8f9fa; font-weight: bold; color: #333;">{{ $submitted_text }}</td>
                        <td align="center"><a type="button" class="btn btn-primary btn-lg px-3" href="{{ url('/vatreportdetail?fromdate='.$fromdate.'&todate='.$todate.'&type=5') }}"><i class="fas fa-eye"></i></a></td>
                        </tr>
                </tbody>

                <tfoot>
                        <tr>
                        <th>{{ \App\Support\AccountCodes::vatPayableLabel(false, true) }}</th>
                        <th>{{ number_format($vatbalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        </tr>
                </tfoot>

            </table>
          </div>
        </div>

        <br><hr><br>

        <div class="row">
          <div class="col-lg-3 col-6 mb-3">
            <div class="small-box bg-info shadow-sm p-3 rounded">
              <div class="inner text-white">
                <h4 style="font-weight: bold;">{{ number_format($box1_total_sales, $amount_accuracy) }} {{ fetchcurrencyabb(1) }}</h4>
                <p class="mb-0 font-weight-bold">Total Sales</p>
              </div>
              <div class="icon" style="color: rgba(255,255,255,0.3); font-size: 40px; position: absolute; right: 15px; top: 15px;">
                <i class="fas fa-shopping-cart"></i>
              </div>
            </div>
          </div>

          <div class="col-lg-3 col-6 mb-3">
            <div class="small-box bg-success shadow-sm p-3 rounded">
              <div class="inner text-white">
                <h4 style="font-weight: bold;">{{ number_format($box2_vat_credited, $amount_accuracy) }} {{ fetchcurrencyabb(1) }}</h4>
                <p class="mb-0 font-weight-bold">Total VAT Credited</p>
              </div>
              <div class="icon" style="color: rgba(255,255,255,0.3); font-size: 40px; position: absolute; right: 15px; top: 15px;">
                <i class="fas fa-file-invoice-dollar"></i>
              </div>
            </div>
          </div>

          <div class="col-lg-3 col-6 mb-3">
            <div class="small-box bg-warning shadow-sm p-3 rounded">
              <div class="inner text-dark">
                <h4 style="font-weight: bold;">{{ number_format($box3_sales_amount, $amount_accuracy) }} {{ fetchcurrencyabb(1) }}</h4>
                <p class="mb-0 font-weight-bold">Sales Amount</p>
              </div>
              <div class="icon" style="color: rgba(0,0,0,0.2); font-size: 40px; position: absolute; right: 15px; top: 15px;">
                <i class="fas fa-calculator"></i>
              </div>
            </div>
          </div>

          <div class="col-lg-3 col-6 mb-3">
            <div class="small-box bg-danger shadow-sm p-3 rounded">
              <div class="inner text-white">
                <h4 style="font-weight: bold;">{{ number_format($box4_zero_rated, $amount_accuracy) }} {{ fetchcurrencyabb(1) }}</h4>
                <p class="mb-0 font-weight-bold">Zero Rated Sales</p>
              </div>
              <div class="icon" style="color: rgba(255,255,255,0.3); font-size: 40px; position: absolute; right: 15px; top: 15px;">
                <i class="fas fa-percent"></i>
              </div>
            </div>
          </div>
        </div>

        {{-- added after the port: the sales and purchases per VAT code of the items (VatRegisterService::byVatCode()) --}}
        <h5 class="font-weight-bold mt-3">By VAT Code</h5>
        <p class="text-muted small">Every line of the sales and purchases (VAT free, returns taken off) by the VAT code of its item; the VAT columns add up to VAT on Sales &minus; VAT on Sales Return and VAT on Purchase &minus; VAT on Purchase Return.</p>
        @include('partials.vat-by-code-table', [
            'money' => fn (float $value): string => number_format($value, $amount_accuracy).' <b>'.e(fetchcurrencyabb(1)).'</b>',
            'tableClass' => 'table table-bordered table-striped table-sm',
            'numClass' => 'text-right',
        ])

        </div>
      </div>

    </section>
  </div>
@endsection

@push('scripts')
<script>
function setPresetDates(from, to) {
  var branch = $('#branch').val();
  window.location = window.location.pathname + "?fromdate=" + from + "&todate=" + to + "&branch=" + branch;
}

$(document).ready (function (){

  var branch = "{{ $branch }}";

  if(branch == "branch"){
    $("#branch").val(0);
  }else{
    $("#branch").val(branch);
  }

    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title : 'VAT Report', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'VAT Report', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title : 'VAT Report', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'VAT Report', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title : 'VAT Report', footer : true   }
],
sort : false,
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',
   })

   $("#filterbydate").on("click", function () {
    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+"&branch="+$('#branch').val();
   });

});
</script>
@endpush
