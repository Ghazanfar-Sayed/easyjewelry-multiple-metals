{{-- Port of balancesheet.php --}}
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
          <h3 class="card-title">Balance Sheet</h3>

        </div>
        <div class="card-body">



        <br>
        <br>



        <h3 style="text-align:center"><b>Capital (Partners & Equities)</b></h3>
        </br>


        <table class="table table-bordered" id="partnersandequities" width="100%" >

            <thead>
                <tr>
                    <th>Name</th>
                    <th>Metal Balance</th>
                    <th>Currency Balance</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($partyrows as $row)
                @php($rowparty = $row['party'])
                        <tr>
                        <td><b>{{ fetchbranchname($rowparty->branch) }}</b> : {{ $rowparty->party_name.' '.$rowparty->contact_number }} ({{ fetchcurrencyabb($rowparty->currency) }})</td>
                        <td>{{ number_format($row['metalbalance'], $weight_accuracy) }} <b>g</b></td>
                        <td>{{ number_format($row['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowparty->currency) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partystatement?id='.$rowparty->id) }}"><i class="fas fa-eye"></i></a></td>

                        </tr>
                @endforeach
            </tbody>

            <tfoot>

                    <tr>
                    {{-- the partners above are the breakdown of the Shareholders account --}}
                    <th>{{ \App\Models\Account::shareholdersLabel() }}</th>
                    <th>{{ number_format((float) $totalmetalbalance, $weight_accuracy) }} <b>g</b></th>
                    <th>{{ number_format((float) $totalcurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th></th>
                    </tr>

            </tfoot>

        </table>

        <br>
        <br>

        <h3 style="text-align:center"><b>Sales</b></h3>
        </br>


                      <table class="table table-bordered" id="sales" width="100%" >

              <thead>
                  <tr>
                  <th>Metal Weight</th>



                  </tr>
              </thead>

              <tbody>
                      <tr>

                      <td data-sort="{{ $totalpweight }}">{{ number_format((float) $totalpweight, $weight_accuracy) }} <b>g</b></td>

                    </tr>
              </tbody>



              </table>

        <br>
        <br>


        <h3 style="text-align:center"><b>Inventory</b></h3>
        </br>

        <table class="table table-bordered" id="inventory" width="100%" >

            <thead>
                <tr>


                <th>Metal Weight</th>


                </tr>
            </thead>

            <tbody>


              <tr>


                  <td>{{ number_format((float) $tpweight, $weight_accuracy) }}  <b>g</b></td>

              </tr>
            </tbody>


            </table>


            <br>
        <br>


        <h3 style="text-align:center"><b><font color="red">Sales + Inventory</font></b></h3>
        </br>

        <table class="table table-bordered" id="salesplusinventory" width="100%" >

            <thead>
                <tr>



                    <th>Metal Weight</th>

                </tr>
            </thead>

            <tbody>

              <tr>

                  <td>{{ number_format((float) ($totalpweight + $tpweight), $weight_accuracy) }}  <b>g</b></td>

              </tr>
            </tbody>


            </table>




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

  var table = $('#sales').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0]}, title : 'Sales', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0]}, title : 'Sales', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0]}, title : 'Sales', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0]}, title : 'Sales', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0]}, title : 'Sales', footer : true   }
]
    });



    var table = $('#partnersandequities').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title : 'Capital (Partners & Equities)', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title : 'Capital (Partners & Equities)', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title : 'Capital (Partners & Equities)', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title : 'Capital (Partners & Equities)', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title : 'Capital (Partners & Equities)', footer : true   }
]
    });


    var table = $('#inventory').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0]}, title : 'Inventory', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0]}, title : 'Inventory', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0]}, title : 'Inventory', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0]}, title : 'Inventory', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0]}, title : 'Inventory', footer : true   }
]
    });


    var table = $('#salesplusinventory').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0]}, title : 'Sales + Inventory', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0]}, title : 'Sales + Inventory', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0]}, title : 'Sales + Inventory', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0]}, title : 'Sales + Inventory', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0]}, title : 'Sales + Inventory', footer : true   }
]
    });







});
</script>
@endpush
