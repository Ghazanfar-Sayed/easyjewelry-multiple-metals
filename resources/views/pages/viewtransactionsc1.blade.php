{{-- Port of viewtransactionsc1.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Currency Transactions</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Transaction</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/entertransactionc'.$branchgetid) }}">Enter Transaction</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>Date</th>
                    <th>Transaction ID</th>
                     <th>Transaction Ref</th>
                    <th>Type</th>
                    <th>Method</th>
                    <th>Party Name</th>
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>

                </tr>
            </thead>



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
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Currency Transactions' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]},title : 'Currency Transactions' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Currency Transactions'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Currency Transactions' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Currency Transactions' }
        ],
        "processing": true,
        "deferRender": true,
        "ajax": {
            "url": "{{ url('/ajax/ajaxviewtransactionsc1') }}", // PHP script that returns all data as JSON
            "type": "POST",
            "dataSrc": ""
        },
        "columns": [
            { "data": "date", "render": function(data, type, row) {
                return '<font color="red"><b>' + row.date + '</b></font>';
            }},
            { "data": "id" },
            { "data": "transactionrefnumber" },
            { "data": "type" },
            { "data": "method" },
            { "data": "partyname" },
            { "data": "amount" },
            { "data": "creator" },
            { "data": "branch" },
            { "data": "printpermit", "orderable": false },
            { "data": "view", "orderable": false },
            { "data": "edit", "orderable": false },
            { "data": "delete", "orderable": false }
        ]
    });


    $('#table').on('click','.btndeleteviewtransactionc', function() {

                    var ptype = 10;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the transaction !",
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
