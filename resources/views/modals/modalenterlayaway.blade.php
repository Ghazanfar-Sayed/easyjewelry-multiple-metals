{{-- Port of modals/modalenterlayaway.php (POST handler: Modals\ModalenterlayawayController) --}}
@php
  // Legacy defined $readonlylayawaydate but echoed $readonlyschemepaymentdate (defined by
  // modaladdschemepayment.php, included earlier); both are "readonly" when role == 2.
  $readonlylayawaydate = "";
  if(\App\Support\Legacy::role() == 2){
    $readonlylayawaydate = "readonly";
  }
  $readonlyschemepaymentdate = $readonlylayawaydate;
@endphp
<form type="action" method="post" action="{{ url('/modals/modalenterlayaway') }}">
@csrf
<div class="modal fade" id="enterlayawaymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-bookmark fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Enter Layaway</b></h3>

      <div class="row">
            <div class="col-md-3">

        <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="enterlayawaydate" id="enterlayawaydate"  autocomplete="off" placeholder="dd/mm/yyyy"  required {{ $readonlyschemepaymentdate }}>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-3">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control enterlayawayparty"  name="enterlayawayparty" id="enterlayawayparty" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty(\App\Support\Legacy::branch(), 0, 1) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>
            </div>

        <div class="col-md-3">
            <label>Item</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">

                    <select  class="form-control itemdetailsidenterlayaway" data-width="100%" name="itemdetailsidenterlayaway" id="itemdetailsidenterlayaway" autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! getavailableitems(\App\Support\Legacy::branch(), 2) !!}</select>
                    <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                    </div>
            </div>

            <br>

        </div>

        <div class="col-md-3">
            <label>Price</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">
                    <input type="text"   class="form-control layawayprice" name="priceenterlayaway" autocomplete="off" placeholder="Price"  required>
                    <div class="input-group-append">
                        <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                    </div>
            </div>

            <br>

        </div>

        <br>
        <br>
        <br>
        <br>
        <br>
        <br>
        <br>
        <br>
        <br>



    </div>

</div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveenterlayaway" name="saveenterlayaway" value="saveenterlayaway">Save</button>

      </div>

      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){

                    $('#enterlayawaydate').datepicker({
                    todayBtn: "linked",
                    autoclose: true,
                    todayHighlight: true,
                    format: 'dd/mm/yyyy',

                }).datepicker('setDate', new Date());

                $(".enterlayawayparty").selectize();

                $(".itemdetailsidenterlayaway").selectize();

                var amount_accuracy = {{ (int) $amount_accuracy }};


                const autonumericamount = {
                modifyValueOnWheel: false,
                unformatOnSubmit : true,
                decimalPlaces : amount_accuracy,
              };

            AutoNumeric.multiple(".layawayprice",null, autonumericamount);



    });
  </script>
