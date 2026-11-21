{{-- Port of viewparties.php --}}
@extends('layouts.app')

@section('content')
<script>
    function modalshow(id){

    $('#attachmentmodal').modal('show');
    $('#attachmentitemid').val(id);
    $('#attachmenttype').val(4);
    pid = id

        $.ajax({

            url:'{{ url('/ajax/ajaxgetattachmentpath') }}',
            type:'post',
            data:{id:pid,type:4},
            success:function(data){
                $('.filepaths').html(data);
            }

            });

  }
</script>

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Parties</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Parties</h3>
          {{-- E-invoicing W0 (App\Support\PartyEInvoice): business parties (with a TRN) that lack buyer data --}}
          @if ($einvoiceMissingOnly)
            <a href="{{ url('/viewparties') }}" class="btn btn-sm btn-outline-secondary ml-3" title="Show every party"><i class="fas fa-times"></i> {{ \App\Support\PartyEInvoice::FILTER_LABEL }} ({{ $einvoiceMissing }})</a>
          @elseif ($einvoiceMissing > 0)
            <a href="{{ url('/viewparties?einvoice=missing') }}" class="btn btn-sm btn-outline-warning ml-3"><i class="fas fa-file-invoice"></i> {{ \App\Support\PartyEInvoice::FILTER_LABEL }}: {{ $einvoiceMissing }}</a>
          @endif
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addpartymodal" data-backdrop="static" data-keyboard="false">Add Party</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                <th>Type</th>

                    <th>ID</th>
                    <th>Name</th>
                    <th>Description</th>
                    <th>Contact Number</th>
                    <th>Email</th>
                    <th>TRN</th>
                    <th>E-invoice</th>
                    <th>Currency</th>
                    <th>Branch</th>
                    <th>Attachment(s)</th>
                    <th>Edit</th>
                    <th>Delete</th>
                    <th>History</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowparty = $row['party'])
                <tr>
                <td><b>{{ $row['type'] }}</b></td>


                    <td><b>{{ $rowparty->id }}<b></td>
                    <td>{{ fetchpartyname($rowparty->id) }}</td>
                    <td>{!! $rowparty->description !!}</td>
                    <td>{{ $rowparty->contact_number }}</td>
                    <td>{{ $rowparty->email }}</td>
                    <td>{{ $rowparty->trn }}</td>
                    <td>@if ($row['einvoice'])<span class="badge {{ $row['einvoice']['class'] }}" title="{{ $row['einvoice']['tooltip'] }}" data-toggle="tooltip">{{ $row['einvoice']['label'] }}</span>@endif</td>
                    <td>{{ fetchcurrencyabb($rowparty->currency) }}</td>
                    <td><b>{{ fetchbranchname($rowparty->branch) }}</b></td>
                    <td>
                    <button type="button" class="btn btn-{{ $row['attachmentbtncolor'] }}" onclick="modalshow({{ $rowparty->id }});"><i class="fas fa-paperclip"></i>  {{ $row['attachmentcount'] }}</button>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowparty->id }}"   class="btn btn-warning btneditviewparty" style="width:100%" {{ $row['disabledsalesman'] }}><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowparty->id }}"  class="btn btn-danger btndeleteviewparty" style="width:100%" {{ $row['disabled'] }} {{ $row['disabledsalesman'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                    {{-- added after the port: every document of the party (Transaction Search) --}}
                    <td>
                    <a href="{{ url('/transactionsearch?party='.$rowparty->id) }}" class="btn btn-info" style="width:100%" title="History"><i style="color:#ffffff" class="fas fa-history"></i></a>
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
        "paging": false,
        dom: 'Bfrtip',
        rowGroup: {
        dataSrc:[0]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Parties'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]},title: 'Parties'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Parties' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Parties'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title: 'Parties'  }
]
    });

    table.column(0).visible(false)


    $('#table').on('click','.btneditviewparty', function() {

                var ptype = 5;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#editpartyid').val(data['id']);
                            $('#partynameeditparty').val(data['party_name']);
                            $('#typeeditparty').val(data['type']);
                            $('#typeeditparty').change();
                            $('#descriptioneditparty').val(data['description']);
                            // the dialling-code picker and the digits after it ('' = a number saved without a code)
                            $('#contact_countryeditparty')[0].selectize.setValue(data['contact_country'] || '', true);
                            $('#contact_numbereditparty').val(data['contact_local'] || '');
                            $('#emailneditparty').val(data['email']);
                            $('#trneditparty').val(data['trn']);
                            $('#currencyeditparty').val(data['currency']);
                            $('#brancheditparty').val(data['branch']);
                            // the branch stays while the party has records there (legacy: always read-only)
                            $('#brancheditparty').attr('tabindex', data['branchlocked'] ? -1 : null)
                              .css('pointer-events', data['branchlocked'] ? 'none' : '')
                              .attr('readonly', data['branchlocked'] ? true : null);
                            $('#brancheditpartylocked').text(data['branchlocked'] ? 'Has records in this branch, so it cannot be moved.' : '');

                            // KYC block: the selects carry the stored text as their option label,
                            // so an unknown or empty value falls back to the "Select ..." option
                            $('#placeofbirtheditparty').val(data['placeofbirth']);
                            // a never-filled date column reads back as 0000-00-00, which no date input accepts
                            $('#birthdayeditparty').val((data['birthday'] || '').substr(0, 10).startsWith('0000') ? '' : (data['birthday'] || '').substr(0, 10));
                            $('#pideditparty').val(data['pid']);
                            // a nationality typed before the country list stays, as its own option
                            var nationalityeditparty = $('#nationalityeditparty')[0].selectize, nationality = data['nationality'] || '';
                            if (nationality !== '' && !nationalityeditparty.options[nationality]) {
                              nationalityeditparty.addOption({ value: nationality, text: nationality });
                            }
                            nationalityeditparty.setValue(nationality, true);
                            $('#resedentialstatuseditparty').val(data['resedentialstatus'] || '');
                            $('#addresseditparty').val(data['address']);
                            $('#sourceoffundeditparty').val(data['sourceoffund'] || '');
                            $('#politicalconnectioneditparty').val(data['politicalconnection'] || '');
                            $('#employmentstatuseditparty').val(data['employmentstatus'] || '');
                            $('#employmentdetailseditparty').val(data['employmentdetails']);

                            // FTA plan F3: tax profile (modals/partials/party-tax-fields)
                            $('#countryeditparty').val(data['country'] || 'AE');
                            $('#emirateeditparty').val(data['emirate'] || '');
                            $('#vatregisterededitparty').prop('checked', data['vat_registered'] == 1);
                            $('#rcdeclarationdateeditparty').val(data['rc_declaration_date'] || '');
                            $('#rcdeclarationexpiryeditparty').val(data['rc_declaration_expiry'] || '');
                            $('#rcdeclarationrefeditparty').val(data['rc_declaration_ref'] || '');
                            $('#selfbillingrefeditparty').val(data['self_billing_ref'] || '');
                            $('#selfbillingfromeditparty').val(data['self_billing_from'] || '');
                            $('#selfbillingtoeditparty').val(data['self_billing_to'] || '');
                            $('#selfbillingeditparty').val($.trim(data['self_billing_ref'] || '') !== '' ? '1' : '0').change();
                            // E-invoicing W0: the buyer data (App\Support\PartyEInvoice)
                            $('#cityeditparty').val(data['city'] || '');
                            $('#legalregtypeeditparty').val(data['legal_reg_type'] || '');
                            $('#legalregideditparty').val(data['legal_reg_id'] || '');
                            $('#legalregauthorityeditparty').val(data['legal_reg_authority'] || '');
                            $('#legalregcountryeditparty').val(data['legal_reg_country'] || '');
                            $('#countryeditparty').change();
                          }

                    })

                    $('#editpartymodal').modal({
                backdrop: 'static',
                keyboard: false
            });
    });


    $('#table').on('click','.btndeleteviewparty', function() {


                    var ptype = 5;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the party !",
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
