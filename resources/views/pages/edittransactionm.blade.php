{{-- Port of edittransactionm.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/edittransactionm?id='.$id) }}" >
  <x-edit-guard doc="transaction_metal" />
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Transactions</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">


        <div class="row">
        <div class="col-md-2">

        <h3 class="card-title">Edit Transaction</h3>

        </div>

        <div class="col-md-8">
        </div>

        <div class="col-md-2">
        <h3 class="card-title" style="float:right"><b><span class="branchnameedittransactionm">{{ fetchbranchname($branch) }}</span></b></h3>
        <input style="display:none" name="edittransactionmbranch" value="{{ $branch }}"/>
        </div>

      </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Transaction #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="transactionnumber" id="transactionnumber"  value="{{ $nexttransactionid }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

           <div class="col-md-2">
               <label>Transaction Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="transactionrefnumber" id="transactionrefnumber"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

                              <div class="col-md-2">
</div>

                    <div class="col-md-2">

<label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" required>

        <div class="input-group-append">
          <span class="input-group-text"><b>$</b></span>
        </div>
      </div>

</div>

<div class="col-md-2">

    <label>Rate (g)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
        <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" required>

        <div class="input-group-append">
          <span class="input-group-text"><b>AED</b></span>
        </div>
      </div>

</div>


<div class="col-md-2">
<label>Exchanage Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group">
      <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate"  placeholder="Exchange Rate ($/AED)"  autocomplete="off" required>

        <div class="input-group-append">
          <span class="input-group-text"><b>$/AED</b></span>
        </div>

</div>





</div>
          </div>


        <br>

        <div class="row">

        <div class="col-md-3">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          {{-- Normal: Type + Party; P2P: From Party -> To Party. The kind is fixed on edit (App\Support\MetalTransactionKind). --}}
          <div class="col-md-3">
            <label>Kind</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control" id="kind" disabled>
                  @foreach (\App\Support\MetalTransactionKind::OPTIONS as $kindvalue => $kindlabel)
                    <option value="{{ $kindvalue }}" @selected($kind === $kindvalue)>{{ $kindlabel }}</option>
                  @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-exchange-alt" style="color:black"></i></span>
                  </div>
          </div>
            </div>

            <div class="col-md-3 normal-only">
                    <label>Type </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                        <select  class="form-control" name="type" id="type"  required>
                        <option value="" disabled selected>Select Type</option>
                        <option value="1">Pay</option>
                        <option value="2">Receive</option>
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                        </div>
          </div>
        </div>

          <div class="col-md-3">
            <label id="partylabel">Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-party-button')
                <div class="input-group" >
                  <select  class="form-control party" name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
                @include('partials.add-party-hint')
            </div>

                  <div class="col-md-3 p2p-only">
            <label>To Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-party-button')
                <div class="input-group" >
                  <select  class="form-control toparty"  name="toparty" id="toparty" autocomplete="off"   ><option value="" disabled selected>Select To Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
                @include('partials.add-party-hint')
            </div>



      </div>


        <br>
        <br>
        <div class="input-group mb-3">
        <div class="input-group-prepend" >
                            <span class="input-group-text" ><b>Memo</b></span>
                        </div>
                        <input type="text" class="form-control memo" id="memo" name="memo" aria-label="Memo" autocomplete="off">

        </div>

        <br>
        <br>

             <table id="table" class="table table-bordered">
          <thead>
            <th>Item</th>
            <th>Actual Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Pure Weight</th>
            <th>
                <a  class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
            </th>

          </thead>


          <tbody>
            <tr>



            </tr>
          </tbody>

        </table>



        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="saveedittransaction" name="saveedittransaction" value="1" style="float:right">Save</button>

        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

</form>
@endsection

@push('scripts')
<script>
$(document).ready (function (){




  $(".party,.toparty").selectize();

  @include('partials.metal-transaction-kind-js')

  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })



  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};





  const autonumeric= {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : 0
     };

  AutoNumeric.multiple(".autonumeric",null, autonumeric);


  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple(".autonumericweight",null, autonumericweight);

  var count  = 0
  $(document).on('click','.btnadd', function(){

            count ++;

            var html='';

            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select class="form-control pid pid'+count+'" name="item_id[]" id="'+count+'"   style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! $availableitems !!}</select></td>';
            html+='<td><input type="text"   class="form-control autonumericweightrow'+count+'  ppurity ppurity'+count+'" name="productpurity[]" autocomplete="off" placeholder="Purity"  required></td>'
            html+='<td><input type="text" class="form-control  pqty pqty'+count+'   autonumericrow'+count+'" name="productqty[]" autocomplete="off" placeholder="Quantity"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight pgweight'+count+' autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            html+='<td><input type="text"   class="form-control ppweight ppweight'+count+' autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a></td>';

            html+='</tr>';


            $('#table').append(html);


            $('.pid'+count).selectize();

            AutoNumeric.multiple(".autonumericrow"+count,null, autonumeric);
            AutoNumeric.multiple(".autonumericweightrow"+count,null, autonumericweight);


            $(".pid").on('change' , function(e){


                var rowcount = $(this).attr("id");

                var pid = $(this).val();
                var ptype = 7;


                $.ajax({


                                url:"{{ url('/ajax/ajaxedit') }}",
                                method:"get",
                                data:{id:pid,type:ptype},
                                success:function(data){

                                  AutoNumeric.getAutoNumericElement('.ppurity'+rowcount).set(data['actual_purity']);

                                  AutoNumeric.getAutoNumericElement('.pgweight'+rowcount).set("");
                                  AutoNumeric.getAutoNumericElement('.ppweight'+rowcount).set("");
                                  AutoNumeric.getAutoNumericElement('.pqty'+rowcount).set("");


                                }

                    })

              });


              $(".pgweight,.ppurity").on('change keyup' , function(e){

                  var tr = $(this).parent().parent();
                  var rowcount = tr.find(".pid").attr("id");


                      var val = tr.find('.pgweight').val().replace(/,/g,'') * tr.find('.ppurity').val().replace(/,/g,'');

                      AutoNumeric.getAutoNumericElement('.ppweight'+rowcount).set(val);

              });







  });

  $(document).on('click','.btnremove', function(){

    $(this).closest('tr').remove();

  })

  const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);


  $('#transactionnumber').val({{ (int) $rowedittransactionm->id }});
    $('#transactionrefnumber').val({!! json_encode((string) $rowedittransactionm->transactionrefnumber) !!});
    $('#type').val({{ (int) $rowedittransactionm->type }});
    $('#date').val("{{ date('d/m/Y', strtotime($rowedittransactionm->date)) }} ");
    // A P2P shows From Party -> To Party whatever type it was stored with (MetalTransactionKind::partiesOf()).
    $('#party').data('selectize').setValue({{ (int) $formparty }});
    $('#toparty').data('selectize').setValue({{ (int) $formtoparty }});

    $('#memo').val({!! json_encode((string) $rowedittransactionm->memo) !!});


    AutoNumeric.getAutoNumericElement('#metalozrate').set({{ (float) $rowedittransactionm->metalozrate }});
    AutoNumeric.getAutoNumericElement('#metalgrate').set({{ (float) $rowedittransactionm->metalgrate }});
    AutoNumeric.getAutoNumericElement('#metalexchangerate').set({{ (float) $rowedittransactionm->metalexchangerate }});





    var editcount = 0;
@foreach ($details as $rowedittransactionmdetail)
              console.log(1)

        $('.btnadd').click();
        editcount++;


            $('.pid'+editcount).data('selectize').setValue("0{{ (int) $rowedittransactionmdetail->item_id }}",1);
            AutoNumeric.getAutoNumericElement('.ppurity'+editcount).set({{ (float) $rowedittransactionmdetail->purity }});
            AutoNumeric.getAutoNumericElement('.pqty'+editcount).set({{ (float) $rowedittransactionmdetail->quantity }});
            AutoNumeric.getAutoNumericElement('.pgweight'+editcount).set({{ (float) $rowedittransactionmdetail->gweight }});
            AutoNumeric.getAutoNumericElement('.ppweight'+editcount).set({{ (float) $rowedittransactionmdetail->pweight }});



@endforeach


});
</script>
@endpush
