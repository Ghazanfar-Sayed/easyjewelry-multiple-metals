{{-- Port of viewaccounts.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Accounts</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Accounts</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addaccountmodal" data-backdrop="static" data-keyboard="false">Add Account</button>
          {{-- FTA plan R1.4: system account numbers and the "Number accounts" helper --}}
          <a href="{{ url('/accountcodes') }}" class="btn btn-default btn-flat mr-2" style="float:right"><i class="fas fa-hashtag"></i> Account Numbers</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>ID</th>
                    <th>Account No.</th>
                    <th>Name</th>
                    <th>Description</th>
                    <th>Currency</th>
                    <th>Branch</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowaccount = $row['account'])
                <tr>

                    <td><b>{{ $rowaccount->id }}<b></td>
                    {{-- FTA plan R1.4: the QuickBooks account number (a Shareholders account: the system one) --}}
                    <td>{{ (int) $rowaccount->type === \App\Models\Account::SHAREHOLDERS ? \App\Support\AccountCodes::system('shareholders') : $rowaccount->code }}</td>
                    <td><b>{{ $row['type'] }}</b> > {{ $rowaccount->name }}@if ($subof = \App\Models\Account::subAccountOf($rowaccount->id))<br><small class="text-muted">{{ $subof }}</small>@endif</td>
                    <td>{!! $rowaccount->description !!}</td>
                    <td>{{ fetchcurrencyabb($rowaccount->currency) }}</td>
                    <td><b>{{ fetchbranchname($rowaccount->branch) }}</b></td>
                    <td>
                    <button type="button" id="{{ $rowaccount->id }}"   class="btn btn-warning btneditviewaccount" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <span class="d-block" @if ($row['refusal']) title="{{ $row['refusal'] }}" @endif><button type="button" id="{{ $rowaccount->id }}"  class="btn btn-danger btndeleteviewaccount" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button></span>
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
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Accounts'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]},title: 'Accounts'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Accounts' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Accounts'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Accounts'  }
]
    });

    $('#table').on('click','.btneditviewaccount', function() {
                var ptype = 13;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#editaccountid').val(data['id']);
                            $('#nameeditaccount').val(data['name']);
                            // FTA plan R1.4: the account number (a Shareholders account takes the system one)
                            $('#codeeditaccount').val(data['code'] || '');
                            $('#codeeditaccountwrap').toggle(data['type'] != 11);
                            if( data['parentcategory'] == data['type'] ){
                              $('#typeeditaccount').val(data['type']);

                            }else{
                              $('#typeeditaccount').val(data['type']+"-"+data['parentcategory']);

                            }
                            // the detail type can change within the account's own type
                            if (window.ejLimitEditAccountType) { window.ejLimitEditAccountType(data['type']); }
                            $('#descriptioneditaccount').val(data['description']);
                            $('#currencyeditaccount').val(data['currency']);
                            $('#brancheditaccount').val(data['branch']);

                            // QuickBooks "Is sub-account": a Shareholders account has none and is none
                            var parentselect = $('#parenteditaccount').empty().append($('<option>', {value: '', text: 'Select the parent account'}));
                            $.each(data['parentoptions'] || [], function (i, option) {
                              parentselect.append($('<option>', {value: option.id, text: option.name}));
                            });
                            parentselect.val(data['parent_account'] > 0 ? String(data['parent_account']) : '');
                            $('#subeditaccountwrap').toggle(data['type'] != 11);
                            $('#issubeditaccount').prop('checked', data['parent_account'] > 0).trigger('change');
                          }

                    })

                    $('#editaccountmodal').modal({
                          backdrop: 'static',
                          keyboard: false
                      });
    });

    $('#table').on('click','.btndeleteviewaccount', function() {

                    var ptype = 13;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the account !",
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


                                },
                                error:function(xhr){
                                    var r = xhr.responseJSON || {};
                                    swal(r.title || "Not deleted !", r.message || "The account was not deleted.", "error");
                                }

                                });
                    }
                    });

});


});
</script>
@endpush
