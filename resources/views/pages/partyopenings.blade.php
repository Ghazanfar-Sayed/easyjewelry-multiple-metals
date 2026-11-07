{{-- Port of partyopenings.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Party Openings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Party Openings</h3>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>ID</th>
                    <th>Party Name</th>
                    <th>Branch</th>
                    <th>Edit Date</th>
                    <th>Editor</th>
                    <th>Currency Opening Balance</th>
                    <th>Type</th>
                    <th>Metal Opening Balance</th>
                    <th>Type</th>
                    <th>From</th>

                    <th>Edit</th>
                </tr>
            </thead>

            <tbody>

            @php($metals = \App\Support\Metal::options())
            @foreach ($rows as $r)
                @php($rowparty = $r['party'])
                <tr>

                    <td><b>{{ $rowparty->id }}<b></td>
                    <td>{{ $r['partyname'] }}</td>
                    <td><b>{{ $r['branchname'] }}</b></td>
                    <td><font color="red"><b>{{ $r['opening_edit_date'] }}</b></font></td>
                    <td>{{ $r['opening_editor'] }}</td>
                    <td>{{ number_format((float) $r['currency_opening_balance'], $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td><b>{{ $r['currency_type'] }}</b></td>
                    <td>{{ number_format((float) $r['metal_opening_balance'], $amount_accuracy) }} <b>g</b>@if ((float) $r['metal_opening_balance'] != 0) {{ \App\Support\Metal::label($rowparty->metal_opening_metal_type_id ?? null, $metals) }}@endif</td>
                    <td><b>{{ $r['metal_type'] }}</b></td>
                    <td>{{ $r['from'] }}</td>
                    <td>
                    <button type="button" id="{{ $rowparty->id }}"   class="btn btn-warning btneditpartyopening" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/partyopeningaudit?party='.$rowparty->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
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
        "paging": false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Party Openings'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]},title: 'Party Openings'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Party Openings' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Party Openings'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Party Openings'  }
]
    });


    $('.btneditpartyopening').on('click', function() {
                var ptype = 5;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                                    $('#editpartyopeningid').val(data['id']);
                                    $('#partynameeditpartyopening').val(data['party_name']);
                                    AutoNumeric.getAutoNumericElement('#currencyopeningbalance').set(data['currency_opening_balance']);
                                    $('#currencypartyopening').val(data['currency']);
                                    $('.currency_abbchange_partyopening').html('<b>'+$('#currencypartyopening option:selected').text()+'</b>');
                                    AutoNumeric.getAutoNumericElement('#metalopeningbalance').set(data['metal_opening_balance']);
                                    $('#currencyopeningcreditdebitpartyopening').val(data['currency_opening_creditdebit']);
                                    $('#metalopeningcreditdebitpartyopening').val(data['metal_opening_creditdebit']);
                                    // an unknown metal reads as Gold (App\Support\Metal::normalise)
                                    var metal = data['metal_opening_metal_type_id'] || {{ \App\Support\Metal::GOLD }};
                                    if (! $('#metalopeningmetalpartyopening option[value="' + metal + '"]').length) { metal = {{ \App\Support\Metal::GOLD }}; }
                                    $('#metalopeningmetalpartyopening').val(metal);

                                    var from = $('#openingfrompartyopening').empty().append('<option value="">Select Shareholder</option>');
                                    $.each(data['shareholders'], function(i, shareholder) {
                                        from.append($('<option>').val(shareholder.id).text(shareholder.name));
                                    });
                                    $('#openingfromrowpartyopening').toggle(data['shareholders'].length > 0);
                                    from.val(data['openingfromdefault'] || '').data('needed', data['openingfromneeded']).trigger('openingfrom');

                          }

                    })

            $('#editpartyopeningmodal').modal({
                backdrop: 'static',
                keyboard: false
            });
    });




});
</script>
@endpush
