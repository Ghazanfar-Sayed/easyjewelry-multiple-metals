{{-- Port of accountopenings.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Account Openings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Account Openings</h3>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                <th>Type</th>
                    <th>Subtype</th>
                    <th>ID</th>

                    <th>Name</th>
                    <th>Branch</th>
                    <th>Edit Date</th>
                    <th>Editor</th>
                    <th>Currency Opening Balance</th>
                    <th>From</th>
                    <th>Edit</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $r)
                @php($rowaccount = $r['account'])
                <tr>
                    <td><b>{{ $r['type'] }}</b></td>
                    @if ($r['isparent'])
                    <td>-</td>
                    <td><b>{{ $rowaccount->id }}</b></td>
                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowaccount->name }} ({{ $r['currencyabb'] }}) </td>
                    @else
                    <td><b>{{ $r['subaccountname'] }}</b></td>
                    <td><b>{{ $rowaccount->id }}</b></td>
                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;{{ $rowaccount->name }} ({{ $r['currencyabb'] }}) </td>
                    @endif
                    <td><b>{{ $rowaccount->id }}<b></td>
                    <td><font color="red"><b>{{ $r['opening_edit_date'] }}</b></font></td>
                    <td>{{ $r['opening_editor'] }}</td>
                    <td>{{ number_format((float) $r['currency_opening_balance'], $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td>{{ $r['from'] }}</td>
                    <td>
                    <button type="button" id="{{ $rowaccount->id }}"   class="btn btn-warning btneditaccountopening" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/accountopeningaudit?account='.$rowaccount->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>

                </tr>
            @endforeach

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
    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        rowGroup: {
        dataSrc:[0,1]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Account Openings'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]},title: 'Account Openings'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Account Openings' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Account Openings'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Account Openings'  }
]
    });

    table.column(0).visible(false)
    table.column(1).visible(false)
    table.column(2).visible(false)


    // through the table: the rows of its other pages are not on the page yet
    $('#table').on('click','.btneditaccountopening', function() {
                var ptype = 13;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                                    $('#editaccountopeningid').val(data['id']);
                                    $('#nameeditaccountopening').val(data['name']);
                                    AutoNumeric.getAutoNumericElement('#currencyopeningbalance_ao').set(data['currency_opening_balance']);
                                    $('#currencyaccountopening_ao').val(data['currency']);
                                    $('.currency_abbchange_accountopening').html('<b>'+$('#currencyaccountopening_ao option:selected').text()+'</b>');

                                    var from = $('#openingfromaccountopening').empty().append('<option value="">Select Shareholder</option>');
                                    $.each(data['shareholders'], function(i, shareholder) {
                                        from.append($('<option>').val(shareholder.id).text(shareholder.name));
                                    });
                                    $('#openingfromrowaccountopening').toggle(data['shareholders'].length > 0);
                                    from.val(data['openingfromdefault'] || '').data('needed', data['openingfromneeded']).trigger('openingfrom');

                          }

                    })

            $('#editaccountopeningmodal').modal({
                backdrop: 'static',
                keyboard: false
            });
    });




});
</script>
@endpush
