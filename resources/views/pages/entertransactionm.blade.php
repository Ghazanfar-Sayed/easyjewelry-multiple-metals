{{-- Port of entertransactionm.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/entertransactionm?branch='.$branch) }}" >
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
            <div class="col-sm-6">
                @include('partials.partybalance')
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

              <h3 class="card-title">Enter Transaction</h3>

              </div>

              <div class="col-md-8">
              </div>

            <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnameentertransactionm">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" name="entertransactionmbranch" value="{{ $branch }}"/>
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
                <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate"  placeholder="Exchange Rate ($/AED)" value="{{ number_format((float) $usd_aed_rate, (int) $exchange_rate_accuracy) }}"  autocomplete="off" required>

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

            {{-- Normal: Type + Party (the company is the other side); P2P: From Party -> To Party (App\Support\MetalTransactionKind) --}}
            <div class="col-md-3">
            <label>Kind</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control" name="kind" id="kind" required>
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
                        {{-- port-era: ?type=1|2 presets the type (the home page's Pay Supplier Metal) --}}
                        <?php $presetType = in_array((string) request()->query('type'), ['1', '2'], true) ? (string) request()->query('type') : ''; ?>
                        <option value="" disabled @selected($presetType === '')>Select Type</option>
                        <option value="1" @selected($presetType === '1')>Pay</option>
                        <option value="2" @selected($presetType === '2')>Receive</option>
                        </select>
                        <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                        </div>
          </div>
        </div>

            <div class="col-md-3">
            <label id="partylabel">Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> @include('partials.add-party-button')
                <div class="input-group" >
                  <select  class="form-control party"  name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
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
            <th>Purity</th>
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
        {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew) in place of the legacy Save --}}
        @include('partials.save-buttons', ['name' => 'saveentertransaction', 'value' => '1', 'id' => 'saveentertransaction'])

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


  var branch = {{ $branch != null ? (int) $branch : 0 }};

  if(branch == 0){

    $('#togopagemodalchoosebranch').val("{{ url('/entertransactionm') }}?{{ $kind === \App\Support\MetalTransactionKind::P2P ? 'kind='.$kind.'&' : '' }}branch=");


        $('#choosebranchmodal').modal({
                backdrop: 'static',
                keyboard: false
            });



  }



  $(".party,.toparty").selectize();

  @include('partials.metal-transaction-kind-js')

  $('.party').on('change', function() {

    var pid = $(this).val();


            $.ajax({

                      url:"{{ url('/ajax/ajaxgetpartybal') }}",
                      method:"get",
                      data:{id:pid},
                      success:function(data){
                        $("#partynamepartybalance").html("<h4><b>"+data[0]+"</b></h4>");
                        AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
                        AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);
                      },dataType:"json"

                })

});

  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());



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
            html+='<td><input type="text"   class="form-control autonumericweightrow'+count+'  ppurity ppurity'+count+'" name="productpurity[]" autocomplete="off" placeholder="Purity"  required></td>';
            html+='<td><input type="text" class="form-control  pqty pqty'+count+'   autonumericrow'+count+'" name="productqty[]" autocomplete="off" placeholder="Quantity" min="0" value="0"  required ></td>';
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
                                  AutoNumeric.getAutoNumericElement('.pqty'+rowcount).set(0);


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


      $(document).on('change keyup','#metalgrate,#metalozrate,#metalexchangerate', function(){

                            // The plain 31.1035 g per troy ounce: $grams_per_ounce_rate already holds the
                            // USD -> AED conversion, so with the exchange rate on top the legacy formula
                            // gave a gram rate $/AED times too big (TransactionMath::ozToG / gToOz).
                            var grams_per_ounce = {{ (float) $grams_per_ounce }};



                  if( $(this).attr("id") == "metalgrate" ){

                      var metalozrate = ( $(this).val().replace(/,/g,'') * grams_per_ounce )   /  $('#metalexchangerate').val().replace(/,/g,'');
                      AutoNumeric.getAutoNumericElement('#metalozrate').set(metalozrate);

                      }else if( $(this).attr("id") == "metalozrate"){
                      var metalgrate = ( $(this).val().replace(/,/g,'') / grams_per_ounce )   * $('#metalexchangerate').val().replace(/,/g,'');
                      AutoNumeric.getAutoNumericElement('#metalgrate').set(metalgrate);
                    }



          });

    var goldrate = {{ fetchgoldrate() }};
      if (goldrate != 0){
        AutoNumeric.getAutoNumericElement('#metalozrate').set(goldrate);
        $('#metalozrate').change();

      }



});
</script>
@endpush
