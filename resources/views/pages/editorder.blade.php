{{-- Port of editorder.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/editorder?id='.$id) }}" >
  <x-edit-guard doc="order" />
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Enter Order</h1>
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

            <h3 class="card-title">Enter Order</h3>

            </div>

            <div class="col-md-8"></div>

            <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnameenterorder">{{ fetchbranchname($branchid) }}</span></b></h3>
            <input style="display:none" name="enterorderbranch" value="{{ $branchid }}"/>
            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Order #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="ordernumber" id="ordernumber"  autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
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
                  <select  class="form-control party" name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branchid) !!}</select>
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
                            <span class="input-group-text" ><b>Details</b></span>
                        </div>
                        <textarea type="text" class="form-control details" id="details" name="details" aria-label="details" style="height: 100px;" autocomplete="off"></textarea>

        </div>




        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="saveeditorder" name="saveeditorder" style="float:right">Save</button>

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


var branch = {{ (int) $branchid }};

if(branch == 0){

  $('#togopagemodalchoosebranch').val("{{ url('/enterorder') }}?branch=");


      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });



}






  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })


  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};



  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);


  const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);

  $(".party").selectize();



  $('.party').on('change', function() {


var pid = $(this).val();



  $.ajax({

    url:"{{ url('/ajax/ajaxgetpartybal') }}",
    method:"get",
    data:{id:pid},
    success:function(data){
      $("#partynamepartybalance").html("<h4><b>"+data[0]+"</b></h4>");
      $(".currency_abbpartybalance").html("<b>"+data[4]+"</b>");

      AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
      AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);



      $('#currency').val(data[3]);
      $('#currencyabb').val(data[4]);
      $(".currency_abbchange").html("<b>"+data[4]+"</b>");



    },dataType:"json"

    })






});


    $('#ordernumber').val({{ (int) $roweditorder->id }});
    $('#party').data('selectize').setValue("{{ $roweditorder->party }}" ,1);
    $('#date').val("{{ date('d/m/Y', strtotime((string) $roweditorder->date)) }}");
    $('#details').val(@json(($roweditorder->details ?? '').' '));



});
</script>
@endpush
