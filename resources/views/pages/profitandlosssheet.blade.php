{{-- Port of profitandlosssheet.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $metalTabs->title('Metal & Currency Position') }}
            <small class="d-block text-muted" style="font-weight:400">What the company holds and owes in metal and currency, plus the FIFO gross profit of the non-barcoded items</small>
          </h3>

        </div>
        <div class="card-body">

        {{-- one tab per metal the branch trades (App\Support\MetalTabs): "All metals" values the metal, a metal tab shows its grams --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        <div class="daterangefilter">

          <div class="row">

          <div class="col-md-4">
            <div class="input-group">
                <div class="input-group-prepend">
                      <span class="input-group-text"><b>From</b></span>
                    </div>
                    <input type="text" class="form-control"  id="fromdate" value="{{ $getfromdate }}"  autocomplete="off" placeholder="dd/mm/yyyy">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                    </div>

            </div>
          </div>

          <div class="col-md-4">
            <div class="input-group">

                    <div class="input-group-prepend">
                      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                    </div>
                    <input type="text" class="form-control"  id="todate" value="{{ $gettodate }}"  autocomplete="off" placeholder="dd/mm/yyyy">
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

          <br>
          <br>

          @if ($metalTabs->isAll())
          {{-- "All metals": every metal at its own rate per pure gram (App\Services\MetalPosition) --}}
          <div class="row metal-rates">
            <div class="col-md-6 offset-md-6">
              <label>Metal Rates</label> <small class="text-muted">each metal is valued at its own rate per pure gram; the Metal Value adds them up</small>
              <table class="table table-sm table-bordered">
                <thead><tr><th>Metal</th><th>Rate (Ounce)</th><th>Rate (g)</th></tr></thead>
                <tbody>
                @foreach ($metalposition['rates'] as $name => $metalrates)
                  <tr>
                    <td>{{ $name }}</td>
                    <td>{{ $metalrates['ozrate'] === null ? '' : number_format($metalrates['ozrate'], $metalrates['accuracy']) }} <b>$</b></td>
                    <td>{{ $metalrates['grate'] === null ? '' : number_format($metalrates['grate'], $metalrates['accuracy']) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                  </tr>
                @endforeach
                </tbody>
              </table>
            </div>
          </div>
          @else

          <div class="row">

          <div class="col-md-2">

          </div>

          <div class="col-md-2">
          </div>
          <div class="col-md-2">
          </div>

          <div class="col-md-2">

          <label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" required>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                  </div>
                </div>

          </div>

          <div class="col-md-2">

              <label>Rate (g)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" required>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>AED</b></span>
                  </div>
                </div>

        </div>




          <div class="col-md-2">
          <label>Exchanage Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate"  placeholder="Exchange Rate ($/AED)" value="{{ number_format((float) $usd_aed_rate, $exchange_rate_accuracy) }}"  autocomplete="off" required>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$/AED</b></span>
                  </div>

          </div>

          </div>

          </div>
          @endif

          <br>
          <br>


        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Type</th>
                    <th>{{ $metalTabs->isAll() ? 'Metal Value' : 'Metal Amount' }}</th>
                    <th>Currency Amount</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                        <tr>
                        <td>{{ $row['type'] }}</td>
                        @if ($metalTabs->isAll())
                        <td>{{ number_format((float) $row['metalamount'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        @else
                        <td>{{ number_format((float) $row['metalamount'], $weight_accuracy) }} <b>g</b></td>
                        @endif
                        <td>{{ number_format((float) $row['currencyamount'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td align="center"><a type="button" class="btn btn-primary" href="{{ $row['href'] }}"><i class="fas fa-eye"></i></button></td>
                        </tr>
                @endforeach
            </tbody>

            <tfoot>

                    <tr>
                    <th></th>
                    <th><font color="{{ $colormetal }}"><span id="metalvalue">{{ number_format((float) $totalmetalamount, $amount_accuracy) }} </span><b>{{ $metalTabs->isAll() ? fetchcurrencyabb(1) : 'g' }}</b></font></th>
                    <th><font color="{{ $colorcurrency }}"><span id="currencyvalue">{{ number_format((float) $totalcurrencyamount, $amount_accuracy) }}</span> <b>{{ fetchcurrencyabb(1) }}</b></font></th>
                    <th></th>

                    </tr>

            </tfoot>

        </table>

        @unless ($metalTabs->isAll())
        {{-- added with the metal types: the metal total at the tab's rate per pure gram --}}
        <p class="mt-2 mb-0"><b>Metal Value{{ $metalTabs->show() ? ' ('.$metalTabs->label().')' : '' }}:</b>
          <span id="metaltabvalue">{{ number_format((float) $metalposition['value'], $amount_accuracy) }}</span> <b>{{ fetchcurrencyabb(1) }}</b>
          <small class="text-muted">the metal total at its rate per pure gram</small></p>

        <br>
        <br>

        <font size="+2"><label>Profit/Loss Summary</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i></font>

        <br>
        <br>

        <div class="row" style="text-align:center">
          <div class="col-md-6">

          <font size="+2"><label>Metal Value</label></font><br>

          <div class="input-group mb-3">

              <input class="form-control autonumericweight" id="totalmetalvalue" value="0"  readonly/>
                <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>g</b></span>
                </div>

          </div>


          </div>
          <div class="col-md-6 border-left">

          <font size="+2"><label>Currency Value</label></font><br>

          <div class="input-group mb-3">

                          <input class="form-control autonumericamount" id="totalcurrencyvalue" value="0"  readonly/>
                            <div class="input-group-append">
                                <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                            </div>

          </div>

          </div>
        </div>
        @endunless

        {{-- Added after the port: FIFO gross profit of the non-barcoded items --}}
        @include('pages.partials.fifo-profit')




        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready (function (){

  // the title names the open metal tab (App\Support\MetalTabs)
  var title = @json($metalTabs->title('Metal & Currency Position'));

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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : title, footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : title, footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : title, footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : title, footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : title, footer : true   }
],
sort : false,
    });



    // legacy: the two inputs were readonly with no datepicker; the FIFO block needs a period
    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',
   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+"&branch="+$('#branch').val()+"&metal="+encodeURIComponent(@json($metalTabs->current));

   });











  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};





  const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);



  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple(".autonumericweight",null, autonumericweight);



  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);


   $(document).on('change keyup','#metalgrate,#metalozrate,#metalexchangerate', function(){

      var grams_per_ounce_rate = {{ $grams_per_ounce_rate }};
      // Rate (Ounce) <-> Rate (g) use the plain 31.1035 with the exchange rate (TransactionMath::ozToG /
      // gToOz): with grams_per_ounce_rate the gram rate came out $/AED times too big.
      var grams_per_ounce = {{ (float) $grams_per_ounce }};



      if( $(this).attr("id") == "metalgrate" ){

          var metalozrate = ( $(this).val().replace(/,/g,'') * grams_per_ounce )   /  $('#metalexchangerate').val().replace(/,/g,'');
          AutoNumeric.getAutoNumericElement('#metalozrate').set(metalozrate);

          }else if( $(this).attr("id") == "metalozrate"){
          var metalgrate = ( $(this).val().replace(/,/g,'') / grams_per_ounce )   * $('#metalexchangerate').val().replace(/,/g,'');
          AutoNumeric.getAutoNumericElement('#metalgrate').set(metalgrate);
        }


        var metalvalueincurrency =  ( $("#metalvalue").text().replace(/,/g,'') / grams_per_ounce_rate ) * (  $('#metalozrate').val().replace(/,/g,'')  ) ;
        AutoNumeric.getAutoNumericElement('#totalcurrencyvalue').set(Number(metalvalueincurrency) + Number( $('#currencyvalue').val().replace(/,/g,'')) );

        var currenyvalueinmetal=    ( $("#currencyvalue").text().replace(/,/g,'') / (  $('#metalozrate').val().replace(/,/g,'')  ) ) *  grams_per_ounce_rate ;
        AutoNumeric.getAutoNumericElement('#totalmetalvalue').set(Number(currenyvalueinmetal) + Number( $('#metalvalue').text().replace(/,/g,'')) );



      });

       // the open metal's ounce rate (fetchgoldrate() on Gold; no rate box on "All metals")
       var goldrate = {{ (float) $metalposition['ozrate'] }};
      if (goldrate != 0 && $('#metalozrate').length){
        AutoNumeric.getAutoNumericElement('#metalozrate').set(goldrate);
        $('#metalozrate').change();

      }




});
</script>
@endpush
