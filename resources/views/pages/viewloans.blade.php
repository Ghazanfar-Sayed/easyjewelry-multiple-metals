{{-- Port of viewloans.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Loans</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Loans</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterloan') }}">Enter Loan</a>
        </div>
        <div class="card-body">

        @if ($showmetals)
          {{-- the loans whose collateral item is of that metal --}}
          <form method="get" action="{{ url('/viewloans') }}" class="form-inline mb-3" id="loanmetalfilter">
            <label for="loanmetal" class="mr-2"><b>Metal</b></label>
            <select name="metal" id="loanmetal" class="form-control" onchange="this.form.submit()">
              <option value="">All metals</option>
              @foreach ($metals as $metalid => $label)
                <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
              @endforeach
            </select>
          </form>
        @endif

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>Date</th>
                    <th>Loan #</th>
                    <th>Loan Ref</th>
                    <th>Party</th>
                    <th>Item</th>
                    @if ($showmetals)
                    <th>Metal</th>
                    @endif
                    <th>Quantity</th>
                    <th>G.Weight</th>
                    <th>P.Weight</th>
                    <th>Bank</th>
                    <th>Amount</th>
                    <th>Duration</th>
                    <th>MIR</th>
                    <th>Creator</th>
                    <th>Dute Date</th>
                    <th>Interest</th>
                    <th>Status</th>
                    <th>Interest Balance</th>
                    <th>Loan Balance</th>
                    <th>Edit</th>
                    <th>Action</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowloan = $row['loan'])
                <tr>
                    <td data-sort="{{ strtotime($rowloan->date) }}"><b>{{ date('d/M/Y', strtotime($rowloan->date)) }}<b></td>
                    <td><b>{{ $rowloan->id }}<b></td>
                    <td>{{ $rowloan->loanrefnumber }}</td>
                    <td>{{ fetchpartyname($rowloan->party) }}</td>
                    <td>{{ $row['item_code'] }}</td>
                    @if ($showmetals)
                    <td class="ej-metal">{{ $row['metal'] }}</td>
                    @endif
                    <td>{{ $rowloan->quantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowloan->gweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowloan->pweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ $row['bank'] }}</td>
                    <td>{{ number_format((float) $rowloan->amount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td>{{ $rowloan->duration }} <b>Month(s)</b></td>
                    <td>{{ $rowloan->mir }} <b>%</b></td>
                    <td>{{ fetchusername($rowloan->creator) }}</td>
                    <td data-sort="{{ $row['duedate'] }}"><font color="red"><b>{{ date('d/M/Y', $row['duedate']) }}<b></font></td>
                    <td><font color="green">{{ number_format($row['interest'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>

                    <td>{!! $row['status'] !!}</td>

                    <td>{{ number_format($row['interest'] - $row['tpaymentinterest'], $amount_accuracy) }} <b>{{ $currencyabb }}</b> <a type="button" href="{{ url('/viewloanrepayments?id='.$rowloan->id) }}"    class="btn btn-primary btnviewloanrepayments" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ number_format((float) $rowloan->amount - $row['tpaymentloan'], $amount_accuracy) }} <b>{{ $currencyabb }}</b> <a type="button" href="{{ url('/viewloanrepayments?id='.$rowloan->id) }}"    class="btn btn-primary btnviewloanrepayments" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>


                    <td>
                    <a type="button" href="{{ url('/editloan?id='.$rowloan->id) }}"   class="btn btn-warning btneditvieworder" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>

                    @if ((int) $rowloan->status == 1)
                        <td>
                        <button type="button" id="{{ $rowloan->id }}"   class="btn btn-primary btnopenloanviewloan" style="width:100%">Open</button>

                        </td>
                    @else
                        <td>
                        <button type="button" id="{{ $rowloan->id }}"   class="btn btn-success btncloseloanviewloan" style="width:100%">Close</button>
                        </td>
                    @endif

                    <td>
                    <button type="button" id="{{ $rowloan->id }}"  class="btn btn-danger btndeleteviewloan" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
    // the Metal column (a branch that trades several metals) shifts the exported columns by one
    var loanexportcolumns = {!! json_encode($showmetals ? range(0, 18) : range(0, 17)) !!};
    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: loanexportcolumns}, title : 'Loans' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: loanexportcolumns},title : 'Loans' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: loanexportcolumns}, title : 'Loans'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: loanexportcolumns}, title : 'Loans' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: loanexportcolumns}, title : 'Loans' }
]
    });

    $('#table').on('click','.btncloseloanviewloan', function() {

                    var pid = $(this).attr("id");

                    $('#closeloanid').val(pid);

                    console.log($('#closeloanid').val())

                    $('#closeloanmodal').modal({

                    });

    });

    $('#table').on('click','.btnopenloanviewloan', function() {

      var ptdh = $(this);
      var pid = $(this).attr("id");

                  swal({
              title: "Are you sure?",
              icon: "warning",
              buttons: true,
              dangerMode: true,
            })
            .then((willDelete) => {
              if (willDelete) {

                        $.ajax({

                  url:'{{ url('/ajax/ajaxopenloan') }}',
                  type:'post',
                  data:{id:pid},
                  success:function(data){

                      location.reload();
                  }

                  });
      }
      });

      });


    $('#table').on('click','.btndeleteviewloan', function() {


                    var ptype = 29;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the loan !",
                            icon: "warning",
                            buttons: true,
                            dangerMode: true,
                          })
                          .then((willDelete) => {
                            if (willDelete) {

                                      $.ajax({

                                url:'{{ url('/ajax/ajaxdelete') }}',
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
