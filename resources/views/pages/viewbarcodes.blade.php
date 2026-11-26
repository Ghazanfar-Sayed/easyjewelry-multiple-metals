{{-- Port of viewbarcodes.php --}}
@extends('layouts.app')

@push('head')
<style>
  /* search hits marked by the DataTables searchHighlight plugin */
  #table span.highlight {
    background-color: #ffe066;
    border-radius: 2px;
  }
</style>
@endpush

@section('content')
  @include('partials.barcodeprintingsetup')

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Barcodes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $availables == 1 ? 'Unavailable Barcodes' : 'Available Barcodes' }}</h3>
          <a  class="btn btn-primary availabilitybutton" style="float:right">Unavailable Items</a>

        </div>
        <div class="card-body">

          @if (count($metals) > 1)
            {{-- the metal of the barcode's item; keeps ?id= and ?type= --}}
            <form method="get" action="{{ url('/viewbarcodes') }}" class="form-inline mb-3" id="barcodemetalfilter">
              @if ($metalfilterid) <input type="hidden" name="id" value="{{ $metalfilterid }}"> @endif
              @if ($metalfiltertype) <input type="hidden" name="type" value="{{ $metalfiltertype }}"> @endif
              <label for="barcodemetal" class="mr-2"><b>Metal</b></label>
              <select name="metal" id="barcodemetal" class="form-control" onchange="this.form.submit()">
                <option value="">All metals</option>
                @foreach ($metals as $metalid => $label)
                  <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
                @endforeach
              </select>
            </form>
          @endif

          <div class="row">

          <div class="col-md-6">
            <div class="input-group">
                <div class="input-group-prepend">
                      <span class="input-group-text"><b>Min</b></span>
                    </div>
                    <input type="text" class="form-control"  id="minbarcodenumber"   autocomplete="off">
            </div>
          </div>

          <div class="col-md-6">
            <div class="input-group">

                    <div class="input-group-prepend">
                      <span class="input-group-text"><b>Max</b></span>
                    </div>
                    <input type="text" class="form-control"  id="maxbarcodenumber"   autocomplete="off"  >
            </div>
          </div>

          </div>

          <br>
          <br>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Print</th>
                    <th>History</th>
                    <th>In Date</th>
                    <th>In Type</th>
                    <th>In ID</th>
                    <th>Barcode</th>
                    <th>Item Code</th>
                    <th>Metal</th>
                    <th>Purity</th>
                    <th>G.Weight</th>
                    <th>G.Weight Tag</th>
                    <th>Unit Making</th>
                    <th>P.Weight</th>
                    <th>Remarks</th>
                    <th>Location</th>

                    <th>Branch</th>

                    <th>Available</th>
                    <th>Out Date</th>
                    <th>Out Type</th>
                    <th>Out ID</th>

                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                @php($rowbarcode = $row['barcode'])
                <tr>
                    <td><input type="checkbox" class="form-control" ></td>
                    <td><a href="{{ url('/barcodehistory?barcode='.urlencode((string) $rowbarcode->barcode)) }}" target="_blank" class="btn btn-info btn-sm" title="Barcode History"><i style="color:#ffffff" class="fas fa-history"></i></a></td>
                    <td data-sort="{{ $row['indatesort'] }}"><font color="red"><b>{{ $row['indate'] }}<b></font></td>
                    <td><b>{{ $row['name'] }}<b></td>
                    <td>{{ $rowbarcode->in_ref_id }}</td>
                    <td><b>{{ $rowbarcode->barcode }}<b></td>
                    <td>{{ $row['itemcode'] }}</td>
                    <td>{{ $row['metal'] }}</td>
                    <td>{!! $row['purity_display'] !!}</td>
                    <td>{{ number_format((float) $rowbarcode->gweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowbarcode->gweighttag, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowbarcode->unitmaking, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td>{{ number_format((float) $rowbarcode->pweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ $rowbarcode->remarks }}</td>
                    <td>{{ $row['location'] }}</td>
                    <td><b>{{ $row['branchname'] }}</b></td>
                    <td>{!! $row['available'] !!}<input style="display:none" value="{{ $rowbarcode->branch }}" class="eachbranch" >
                    <td ><font color="red"><b>{{ $row['dateout'] }}<b></font></td>
                    <td><b>{{ $row['nameout'] }}<b></td>
                    <td>{{ $row['idout'] }}

                    <input style="display:none"  class="eachitem_code" value="{{ $row['itemcode'] }}">
                    <input style="display:none" class="eachbarcode"  value="{{ $rowbarcode->barcode }}">
                    <input  style="display:none" class="eachgweight"  value="{{ $rowbarcode->gweight }}">
                    <input  style="display:none" class="eachgweighttag"  value="{{ $rowbarcode->gweighttag }}">
                    <input  style="display:none" class="eachremarks"  value="{{ $rowbarcode->remarks }}">

                    </td>
                </tr>
            @endforeach
            </tbody>

        </table>

        <br>
        <br>

        <button type="button"  class="btn btn-warning" style="float:right;margin-left:2%" onclick="generatezplandprint()"><b>Print</b></button>
        <select class="form-control" id="selected_device" style="float:right;width:20%" onchange=onDeviceSelected(this);  ></select>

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
$.fn.dataTable.ext.search.push(
    function( settings, data, dataIndex ) {
        var min = parseInt( $('#minbarcodenumber').val(), 10 );
        var max = parseInt( $('#maxbarcodenumber').val(), 10 );
        var age = parseFloat( data[5] ) || 0;

        if ( ( isNaN( min ) && isNaN( max ) ) ||
             ( isNaN( min ) && age <= max ) ||
             ( min <= age   && isNaN( max ) ) ||
             ( min <= age   && age <= max ) )
        {
            return true;
        }
        return false;
    }
);

$(document).ready (function (){
    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [0,'desc'],
        "columnDefs": [{ "orderable": false, "targets": 1 }],
        "pageLength": 20,
        // marks the searched text in the shown rows (searchHighlight + jquery.highlight in partials.cdns)
        "searchHighlight": true,
        dom: 'Bfrtip',
        // column 1 is the History button (added after the port): the exports skip it like the Print checkbox
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]}, title : 'Metal Barcodes' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]}, title : 'Metal Barcodes'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]}, title : 'Metal Barcodes' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]}, title : 'Metal Barcodes'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]}, title : 'Metal Barcodes'  }
]
    });

     $('#minbarcodenumber, #maxbarcodenumber').keyup( function() {
        table.draw();
    } );


        // the switch stays on the chosen metal
        var metalquery = @json($metal !== null ? 'metal='.$metal : '');
        if ("{{ $availables }}" == "1"){
          $('.availabilitybutton').text("Available Items")
          $('.availabilitybutton').attr("href", window.location.pathname + (metalquery ? "?" + metalquery : ""))

        }else{
          $('.availabilitybutton').text("Unvailable Items" )
          $('.availabilitybutton').attr("href", window.location.pathname+"?type=1" + (metalquery ? "&" + metalquery : ""))

        }

});
</script>
@endpush
