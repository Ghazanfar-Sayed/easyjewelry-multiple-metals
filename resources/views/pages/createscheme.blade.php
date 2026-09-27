{{-- Port of createscheme.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/createscheme?branch='.$branch) }}" >
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Schemes</h1>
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

            <h3 class="card-title">Create Scheme</h3>

            </div>

            <div class="col-md-8"></div>

            <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnamcreatescheme">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" name="createschemecbranch" value="{{ $branch }}"/>
            </div>

          </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-6">
            <label>Scheme #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="schemenumber" id="schemenumber"  value="{{ $nextschemeid }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>


          <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>

          </div>





          </div>




        <br>




        <br>
        <br>


        <div class="row">
            <div class="col-md-4">
            <div class="input-group mb-3">

                        <div class="input-group-prepend"  >
                            <span class="input-group-text" ><b>Start Date</b></span>
                        </div>
                        <input type="text" class="form-control startdate" id="startdate" name="startdate" aria-label="Start Date" autocomplete="off" required>

                        </div>

            </div>
            <div class="col-md-4">
            <div class="input-group mb-3">
                <div class="input-group-prepend" >
                                    <span class="input-group-text" ><b>Name</b></span>
                                </div>
                                <input type="text" class="form-control name" id="name" name="name" aria-label="Name" autocomplete="off">

                </div>

            </div>

            <div class="col-md-4">
                        <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Max Participants</b></span>
                            </div>
                            <input type="number" class="form-control maxparticipants" id="maxparticipants" name="maxparticipants" aria-label="maxparticipants" autocomplete="off" required>
                            <div class="input-group-append">
                                <span class="input-group-text"><b>People</b></span>
                            </div>

            </div>

        </div>
        </div>

        <br>

        <div class="row">
            <div class="col-md-6">
                <div class="input-group mb-3">

                <div class="input-group-prepend" >
                    <span class="input-group-text" ><b>Period</b></span>
                </div>
                <input  class="form-control period" name="period" id="period" autocomplete="off" type="number"  required />
                <div class="input-group-append">
                                <span class="input-group-text"><b>Month(s)</b></span>
                            </div>

                </div>

            </div>
            <div class="col-md-6">
                        <div class="input-group mb-3">
                            <div class="input-group-prepend" >
                                <span class="input-group-text" ><b>Amount Per Period</b></span>
                            </div>
                            <input type="text" class="form-control autonumericamount" id="amount" name="amount" aria-label="Amount" autocomplete="off" required>
                            <div class="input-group-append">
                                <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                            </div>

            </div>

        </div>



                </div>





        <br>


        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="savecreatescheme" name="savecreatescheme" style="float:right">Save</button>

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

  $('#togopagemodalchoosebranch').val("{{ url('/createscheme') }}?branch=");


      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });



}




  $('#date,#startdate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());



  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};


  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
      minimumValue: 0,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);


});
</script>
@endpush
