{{-- Port of editloan.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/editloan?id='.$id) }}" >
  <x-edit-guard doc="loan" />
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Loans</h1>
          </div>
            <div class="col-sm-6">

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

              <h3 class="card-title">Edit Loan</h3>

              </div>

              <div class="col-md-8">
              </div>

            <div class="col-md-2">

            </div>



          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Loan #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="loannumber" id="loannumber"   autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
               <label>Loan Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="loanrefnumber" id="loanrefnumber"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">

          </div>



          </div>


        <br>

        <div class="row">

        <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

            <div class="col-md-6">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" >
                  <select  class="form-control party"  name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty(null, 0, 1) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>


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

        <label>Collateral </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

        <table id="table" class="table table-bordered">
          <thead>
            <th>Item</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Pure Weight</th>

          </thead>


          <tbody>
            <tr>
              <td><select class="form-control pid" name="item_id"   id="pid" style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! $itemoptions !!}</select></td>
              <td><input type="text"   class="form-control autonumericweight  ppurity" name="collateralpurity" autocomplete="off" placeholder="Purity"  required></td>
              <td><input type="text" class="form-control  pqty   autonumeric" name="collateralqty" autocomplete="off" placeholder="Quantity"  required ></td>
              <td><input type="text"   class="form-control  pgweight autonumericweight" name="collateralgweight" autocomplete="off" placeholder="Gross Weight"  required ></td>
              <td><input type="text"   class="form-control ppweight autonumericweight" name="collateralpweight" autocomplete="off" placeholder="Pure Weight"   readonly></td>
            </tr>
          </tbody>

        </table>

</br>
</br>


        <div class="row">

        <div class="col-md-4">
                <div class="input-group mb-3">
                    <div class="input-group-prepend" >
                                        <span class="input-group-text" ><b>Method</b></span>
                                    </div>
                                    <select  class="form-control method" name="method" id="method"  autocomplete="off" required>
                        <option value="" disabled selected>Select Method</option>
                  <option value="1" >Cash</option>
                  <option value="2">Credit/Debit Card</option>
                  <option value="3">Zelle</option>
                  <option value="4">Cheque</option>
                  <option value="5">Bank Wire</option>                          </select>


                    </div>
            </div>

        <div class="col-md-4">
                <div class="input-group mb-3">
                    <div class="input-group-prepend" >
                                        <span class="input-group-text" ><b>Bank</b></span>
                                    </div>
                                    <select  class="form-control bank" name="bank" id="bank"  autocomplete="off" required>
                        <option value="" disabled selected>Select Bank</option>
                        <option value="0"  >Opening</option>
                        {!! fetchselectaccount(1, 1) !!}
                        </select>


                    </div>
            </div>

            <div class="col-md-4">
                <div class="input-group mb-3">
                    <div class="input-group-prepend" >
                                        <span class="input-group-text" ><b>Amount</b></span>
                                    </div>
                                    <input type="text" class="form-control autonumericamount" id="amount" name="amount" aria-label="Amount" autocomplete="off">
                                    <div class="input-group-append">
                                <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                            </div>

                    </div>
            </div>

            <div class="col-md-6">

            <div class="input-group mb-4">
                    <div class="input-group-prepend" >
                                        <span class="input-group-text" ><b>Duration</b></span>
                                    </div>
                                    <input type="number" class="form-control duration" id="duration" name="duration" aria-label="Duration" autocomplete="off">
                                    <div class="input-group-append">
                                <span class="input-group-text"><b>Month(s)</b></span>
                            </div>

                </div>


            </div>

            <div class="col-md-6">
                <div class="input-group mb-3">
                    <div class="input-group-prepend" >
                                        <span class="input-group-text" ><b>MIR</b></span>
                                    </div>
                                    <input type="text" class="form-control autonumericamount" id="mir" name="mir" aria-label="MIR" autocomplete="off">
                                    <div class="input-group-append">
                                <span class="input-group-text"><b>%</b></span>
                            </div>

                    </div>
            </div>

            </div>






        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="saveenterloan" name="saveenterloan" style="float:right">Save</button>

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




  $(".party,.pid").selectize();



  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());

   const autonumeric= {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : 0
     };

  AutoNumeric.multiple(".autonumeric",null, autonumeric);



  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};



  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple(".autonumericweight",null, autonumericweight);

  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
      minimumValue: 0,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);


  $(".pid").on('change' , function(e){


              var pid = $(this).val();
              var tbody=$(this).parent().parent().parent();
              var ptype = 7;


           $.ajax({


                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                            AutoNumeric.getAutoNumericElement('.ppurity').set(data['actual_purity']);

                            AutoNumeric.getAutoNumericElement('.pgweight').set("");
                            AutoNumeric.getAutoNumericElement('.ppweight').set("");
                            AutoNumeric.getAutoNumericElement('.pqty').set("");
                            $('.pbranch').val("");


                          }

               })

             });


    $(".pgweight,.ppurity").on('change keyup' , function(e){


            var val = $('.pgweight').val().replace(/,/g,'') * $('.ppurity').val().replace(/,/g,'');

            AutoNumeric.getAutoNumericElement('.ppweight').set(val);

    });


    $('#loannumber').val({{ (int) $roweditloan->id }});
    $('#loanrefnumber').val("{{ $roweditloan->loanrefnumber }}");

    $('#party').data('selectize').setValue("{{ $roweditloan->party }}" ,1);
    $('#date').val("{{ date('d/m/Y', strtotime($roweditloan->date)) }}");

    $('#memo').val("{{ $roweditloan->memo }}");


    $('.pid').data('selectize').setValue("0{{ $roweditloan->item_id }}" ,1);
    AutoNumeric.getAutoNumericElement('.ppurity').set({{ (float) $roweditloan->purity }});
    AutoNumeric.getAutoNumericElement('.pqty').set({{ (float) $roweditloan->quantity }});
    AutoNumeric.getAutoNumericElement('.pgweight').set({{ (float) $roweditloan->gweight }});
    AutoNumeric.getAutoNumericElement('.ppweight').set({{ (float) $roweditloan->pweight }});

    $('#bank').val({{ (int) $roweditloan->bank }});
    $('#method').val({{ (int) $roweditloan->method }});

    AutoNumeric.getAutoNumericElement('#amount').set({{ (float) $roweditloan->amount }});


    $('#duration').val({{ (int) $roweditloan->duration }});
    AutoNumeric.getAutoNumericElement('#mir').set({{ (float) $roweditloan->mir }});








});
</script>
@endpush
