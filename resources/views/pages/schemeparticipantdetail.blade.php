{{-- Port of schemeparticipantdetail.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Scheme Participant</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Schemes</h3>
          <h3 class="card-title" style="float:right"><b>{{ $rowscheme->name }} : {{ $schemecountid }}</b> : {{ $partyname }}</h3>
        </div>
        <div class="card-body">
        <form type="action" method="post"  action="{{ request()->fullUrl() }}" >
        @csrf

        <table class="table table-bordered" id="table" width="100%" >


            <thead>
                <tr>
                    <th>#</th>
                    <th>Due Date</th>
                    <th>Payment Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Bank</th>
                    <th>Creator</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            @php $count = 0; @endphp
            @foreach ($participants as $rowparticipant)
                @php
                    $method = '';
                    if ((int) $rowparticipant->method == 1) {
                        $method = 'Cash';
                    } elseif ((int) $rowparticipant->method == 2) {
                        $method = 'Credit/Debit Card';
                    } elseif ((int) $rowparticipant->method == 3) {
                        $method = 'Zelle';
                    } elseif ((int) $rowparticipant->method == 4) {
                        $method = 'Cheque';
                    } elseif ((int) $rowparticipant->method == 5) {
                        $method = 'Bank Wire';
                    }
                @endphp
                <tr>

                <td><b>{{ $count + 1 }}<b></td>
                <td><font color="red"><b>{{ date('d/M/Y', strtotime('+'.$count.' months', strtotime($rowscheme->startdate))) }}<b></font></td>
                <td><font color="red"><b>{{ date('d/M/Y', strtotime($rowparticipant->date)) }}<b></font></td>
                <td>{{ number_format((float) $rowparticipant->amount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                <td>{{ $method }}</td>
                <td>{{ fetchaccountname($rowparticipant->bank_account) }}</td>
                <td>{{ fetchusername($rowparticipant->creator) }}</td>
                @if (($count + 1) == $rowcount)
                    <td>
                    <button type="button" id="{{ $rowparticipant->id }}"  title="Delete" class="btn btn-danger btndeleteschemeparticipantdetail" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                @else
                    <td>{{ $rowparticipant->total ?? '' }}</td>
                @endif

                </tr>
                @php $count++; @endphp
            @endforeach


            @php $first = true; @endphp
            @while ($count < (int) $rowscheme->period)
                <tr>

                <td><b>{{ $count + 1 }}<b></td>
                <td><font color="red"><b>{{ date('d/M/Y', strtotime('+'.$count.' months', strtotime($rowscheme->startdate))) }}<b></font></td>
                @php $count++; @endphp
                <td>-</td>
                <td>-</td>
                <td>-</td>
                <td>-</td>
                <td>-</td>
                @if ($first)
                    <td><a data-toggle="modal" data-target="#receivepaymentmodal" data-backdrop="static" data-keyboard="false" class="btn btn-success" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-plus"></i></a></td>
                    @php $first = false; @endphp
                @else
                    <td>-</td>
                @endif

                </tr>
            @endwhile

            </tbody>

        </table>

        @if ((int) ($rowstatus->status ?? 0) == 0)



        <div style="float:right">

        <label>Bonus Amount</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <input  class="form-control closebonusamount" name="closebonusamount" id="closebonusamount"  autocomplete="off" required />
                        <div class="input-group-append">
                            <span class="input-group-text"><b>{{ $currencyabb }}</b></span>
                        </div>
          </div>

          <label>Bank</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control closepaymentbank" name="closepaymentbank" id="closepaymentbank"  autocomplete="off" required>
                        <option value="" disabled selected>Select Bank</option>
                        {!! fetchselectaccount($rowscheme->branch, 1) !!}
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"></span>
                        </div>
                </div>
              </br>
        <button type="submit" class="btn btn-success btn-flat" style="float:right" id="closeparticipant" name="closeparticipant" value="closeparticipant">Close</button>

        </div>

        @elseif ((int) ($rowstatus->status ?? 0) == 1)
          <button  type="button" class="btn btn-danger btn-flat btnopenparticipant" style="float:right" id="{{ $participant }}" >Open</button>
        @endif

            </form>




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
        "paging" : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title : '{{ $rowscheme->name.' : '.$participant.' : '.$partyname }}'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title : '{{ $rowscheme->name.' : '.$participant.' : '.$partyname }}'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title : '{{ $rowscheme->name.' : '.$participant.' : '.$partyname }}' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title : '{{ $rowscheme->name.' : '.$participant.' : '.$partyname }}'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title : '{{ $rowscheme->name.' : '.$participant.' : '.$partyname }}'  }
]
    });


    $('#table').on('click','.btndeleteschemeparticipantdetail', function() {

                var ptype = 24;
                var pid = $(this).attr("id");

                            swal({
                        title: "Are you sure?",
                        text: "Once deleted, you will not be able to recover the payment !",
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

                $(".btnopenparticipant").on('click' , function(e){


                var ptype = 25;
                var pid = $(this).attr("id");

                            swal({
                        title: "Are you sure?",
                        text: "You want to ppen the scheme participant back !",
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
