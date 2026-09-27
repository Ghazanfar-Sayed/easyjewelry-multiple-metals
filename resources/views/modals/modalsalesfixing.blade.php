{{-- Port of modals/modalsalesfixing.php (POST handler: Modals\ModalsalesfixingController) --}}
<form type="action" method="post" action="{{ url('/modals/modalsalesfixing') }}">
@csrf
<div class="modal fade" id="salesfixingmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-info fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Sales Fixing</b></h3>

        <div class="row">

        <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="datesalesfixing" id="datesalesfixing"  autocomplete="off" placeholder="dd/mm/yyyy" required  >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>




      <div class="col-md-6">

            <label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                    <input type="text" class="form-control metalozratesalesfixing" name="metalozratesalesfixing" id="metalozratesalesfixing" placeholder="Rate (Ounce)"   autocomplete="off" required>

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
                            <select  class="form-control partysalesfixing"  name="partysalesfixing" id="partysalesfixing"  autocomplete="off"   required>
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
                      <input type="text" class="form-control" name="referencesalesfixing" id="referencesalesfixing"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <!--

          <div class="col-md-4">

        <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
          <div class="input-group">
            <select  class="form-control branchsalesfixing"  name="branchsalesfixing" id="branchsalesfixing" autocomplete="off"   required>
              <option value="" disabled selected>Select Branch</option>

                </select>
            <div class="input-group-append">
              <span class="input-group-text"><i class="fas fa-store-alt" style="color:black"></i></span>
            </div>
        </div>
        </div>

        -->


        </div>
</br>

<div class="row">


          <div class="col-md-6">
               <label>Quantity </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="quantitysalesfixing" id="quantitysalesfixing"   autocomplete="off" required >
                        <div class="input-group-append">
                        <span class="input-group-text"><b>g</b></span>
                      </div>
              </div>
          </div>

          <div class="col-md-6">
               <label>Total </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="totalsalesfixing" id="totalsalesfixing"   autocomplete="off" required readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><b>AED</b></span>
                      </div>
              </div>
          </div>


          </div>


</div>


      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="savesalesfixing" name="savesalesfixing" value="savesalesfixing">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

<script>
$(document).ready (function (){


  $('#datesalesfixing').datepicker({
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

  AutoNumeric.multiple("#quantitysalesfixing,#metalozratesalesfixing",null, autonumericexchangerate);

  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple("#totalsalesfixing",null, autonumericamount);

  $(".partysalesfixing").selectize();

  $(document).on('change keyup','#metalozratesalesfixing,#quantitysalesfixing', function(){

            var metalvalue = $("#quantitysalesfixing").val().replace(/,/g,'') * ( $('#metalozratesalesfixing').val().replace(/,/g,'') / 31.1035 ) * {{ $usd_aed_rate }} ;

            AutoNumeric.getAutoNumericElement('#totalsalesfixing').set(metalvalue);



      });






});
</script>
