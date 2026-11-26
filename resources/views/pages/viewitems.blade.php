{{-- Port of viewitems.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Items</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Items</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#additemmodal" data-backdrop="static" data-keyboard="false">Add Item</button>
        </div>
        <div class="card-body">

        @if (count($metals) > 1)
          {{-- like the panel's Metal Type filter; the footer then totals that metal only --}}
          <form method="get" action="{{ url('/viewitems') }}" class="form-inline mb-3" id="itemmetalfilter">
            <label for="itemmetal" class="mr-2"><b>Metal</b></label>
            <select name="metal" id="itemmetal" class="form-control" onchange="this.form.submit()">
              <option value="">All metals</option>
              @foreach ($metals as $id => $label)
                <option value="{{ $id }}" @selected($metal === $id)>{{ $label }}</option>
              @endforeach
            </select>
          </form>
        @endif

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Metal Type</th>
                    <th>Karat</th>
                    <th>Item Code</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Standard Purity</th>
                    <th>Actual Purity</th>
                    <th>VAT Code</th>
                    <th>Taxable</th>
                    <th>Barcodeable</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Barcoding Status</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                @php($rowitem = $row['item'])
                <tr>
                    <td><b>{{ $rowitem->id }}<b></td>
                    <td>{{ \App\Support\Metal::label($rowitem->metal_type_id) }}</td>
                    <td>{{ $rowitem->karat }}</td>
                    <td>{{ $rowitem->item_code }}</td>
                    <td>{{ $row['category'] }}</td>
                    <td>{{ $rowitem->description }}</td>
                    <td>{{ number_format($rowitem->standard_purity, $weight_accuracy) }}</td>
                    <td>{{ number_format($rowitem->actual_purity, $weight_accuracy) }}</td>
                    <td>{{ $row['vatcode'] }}</td>
                    <td><b>{{ $row['taxable'] }}</b></td>
                    <td><b>{{ $row['barcodeable'] }}</b></td>
                    <td>{{ number_format($row['quantity'], 0) }} <b>Pc(s)</b></td>
                    <td>{{ number_format($row['gweight'], $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format($row['pweight'], $weight_accuracy) }} <b>g</b></td>
                    <td>{!! $row['status'] !!}</td>
                    {!! $row['viewtd'] !!}
                    <td>
                    <button type="button" id="{{ $rowitem->id }}"   class="btn btn-warning bteneditviewitem" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    @if ($role == 1)
                    {{-- audit log inside the Edit cell: the footer totals row hard-codes 16 columns --}}
                    <a type="button" href="{{ url('/itemaudit?item='.$rowitem->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>
                    <td>
                    <button type="button" id="{{ $rowitem->id }}"  class="btn btn-danger btndeleteviewitem" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
              {{-- one line per metal shown: grams of different metals are never added --}}
              @foreach ($metaltotals as $metalid => $mt)
              <tr class="ej-metal-total" data-metal="{{ $metalid }}">
                  <th></th>
                  <th>{{ count($metaltotals) > 1 || count($metals) > 1 ? $mt['label'] : '' }}</th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th>{{ $mt['quantity'] }}  <b>Pc(s)</b></th>
                  <th>{{ number_format($mt['gweight'], $weight_accuracy) }}  <b>g</b></th>
                  <th>{{ number_format($mt['pweight'], $weight_accuracy) }}  <b>g</b></th>
                  <th></th>
                  <th></th>
                  <th></th>
                  <th></th>
              </tr>
              @endforeach
            </tfoot>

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
    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title: 'Metal Items', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title: 'Metal Items', footer : true },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title: 'Metal Items', footer : true},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title: 'Metal Items', footer : true},
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title: 'Metal Items', footer : true}
]
    });

    $('#table').on('click','.bteneditviewitem', function() {

                var ptype = 7;
                var pid = $(this).attr("id");

                $.ajax({
                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#edititemid').val(data['id']);
                            $('#karatedititem').val(data['karat']);
                            $('#itemcodeedititem').val(data['item_code']);
                            AutoNumeric.getAutoNumericElement('#standard_purityedititem').set(data['standard_purity']);
                            AutoNumeric.getAutoNumericElement('#actual_purityedititem').set(data['actual_purity']);
                            $('#taxableedititem').val(data['taxable']);
                            $('#barcodeableedititem').val(data['barcodeable']);
                            $('#descriptionedititem').val(data['description']);
                            $('#categoryedititem').val(data['category_id'] || '');
                            $('#metaltypeedititem').val(data['metal_type_id'] || {{ \App\Support\Metal::GOLD }});
                            window.ejItemMetalToggle('#metaltypeedititem', data['karat']);
                            $('#vatcodeedititem').val(data['vat_code_id'] || '');
                          }
                    })

                    $('#edititemmodal').modal({
                backdrop: 'static',
                keyboard: false
            });
    });

    $('#table').on('click','.btndeleteviewitem', function() {

                    var ptype = 7;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the item !",
                            icon: "warning",
                            buttons: true,
                            dangerMode: true,
                          })
                          .then((willDelete) => {
                            if (willDelete) {

                                      $.ajax({
                                url:"{{ url('/ajax/ajaxdelete') }}",
                                type:'post',
                                data:{id:pid,type:ptype},
                                success:function(data){
                                  location.reload();
                                }
                                });
                    }
                    });
});

});
</script>
@endpush
