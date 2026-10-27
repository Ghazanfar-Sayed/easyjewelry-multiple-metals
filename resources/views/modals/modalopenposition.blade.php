{{-- Port of modals/modalopenposition.php (POST handler: Modals\ModalopenpositionController) --}}
<form type="action" method="post" action="{{ url('/modals/modalopenposition') }}">
@csrf
<div class="modal fade" id="openpositionmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-chart-line fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Open Position</b></h3>

        <div class="row">

        <div class="col-md-3">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="dateopenposition" id="dateopenposition"  autocomplete="off" placeholder="dd/mm/yyyy" required  >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>


        <div class="col-md-3">

            <label>Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                      <div class="input-group">

                      <select  class="form-control typeopenposition" name="typeopenposition" id="typeopenposition"  autocomplete="off" required>
                          <option value=""   disabled>Select Type</option>
                          <option value="1" selected>Buy (Long)</option>
                          <option value="2">Sell (Short)</option>


                      </select>

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-text-height" style="color:black"></i></span>
                        </div>
                </div>

      </div>

      {{-- Gold or Silver: which sheet of the Trial Balance the position is on (App\Support\Metal) --}}
      <div class="col-md-2">

            <label>Metal</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <select class="form-control" name="metalopenposition" id="metalopenposition" required>
                        @foreach (\App\Support\Metal::options() as $value => $label)
                          <option value="{{ $value }}" @selected($value === \App\Support\Metal::GOLD)>{{ $label }}</option>
                        @endforeach
                      </select>

      </div>

      <div class="col-md-4">

            <label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                    <input type="text" class="form-control metalozrateopenposition" name="metalozrateopenposition" id="metalozrateopenposition" placeholder="Rate (Ounce)"   autocomplete="off" required>

                    <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                    </div>
                </div>

            </div>
        </div>
        </br>
        <div class="row">


          <div class="col-md-6">

                <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                            <select  class="form-control partyopenposition"  name="partyopenposition" id="partyopenposition"  autocomplete="off"   required>
                                <option value="" disabled selected>Select Party</option>
                                {!! fetchselectparty(\App\Support\Legacy::sessionBranch()) !!}
                                </select>
                            <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                            </div>
                    </div>

                    </div>



        <div class="col-md-6">
               <label>Reference </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="referenceopenposition" id="referenceopenposition"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>


          </div>

</br>

<div class="row">


          <div class="col-md-6">
               <label>Quantity </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="quantityopenposition" id="quantityopenposition"   autocomplete="off" required >
                        <div class="input-group-append">
                        <span class="input-group-text"><b>Ounce(s)</b></span>
                      </div>
              </div>
          </div>

          <div class="col-md-6">
               <label>Total </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="totalopenposition" id="totalopenposition"   autocomplete="off" required readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><b>AED</b></span>
                      </div>
              </div>
          </div>


          </div>


</div>


      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveopenposition" name="saveopenposition" value="saveopenposition">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

<script>
$(document).ready (function (){


  $('#dateopenposition').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());

   var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
   var amount_accuracy = {{ (int) $amount_accuracy }};



   const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple("#quantityopenposition,#metalozrateopenposition",null, autonumericexchangerate);

  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple("#totalopenposition",null, autonumericamount);

  $(".partyopenposition").selectize();

  $(document).on('change keyup','#metalozrateopenposition,#quantityopenposition', function(){

            var metalvalue = $("#quantityopenposition").val().replace(/,/g,'') * ( $('#metalozrateopenposition').val().replace(/,/g,'')  ) * 3.674;

            AutoNumeric.getAutoNumericElement('#totalopenposition').set(metalvalue);



      });






});
</script>
