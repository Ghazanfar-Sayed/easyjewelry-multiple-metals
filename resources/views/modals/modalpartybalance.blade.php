{{-- Port of modals/modalpartybalance.php (view only; was commented out of includes/header.php but kept available) --}}

<form type="action" method="post">
@csrf
<div class="modal fade" id="partybalancemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-id-card-alt fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <div id="partynamepartybalance"></div>
      <br>

      <label>Balance </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group mb-3">

                    <div class="input-group-prepend" >
                        <span class="input-group-text"><i class=" fas fa-coins" style="color:black"></i></span>
                    </div>
                        <input type="text" class="form-control" id="metalbalancepartybalance" readonly>
                    <div class="input-group-append">
                        <span class="input-group-text"><b>g</b></span>
                    </div>

            </div>


            <div class="input-group mb-3">

                    <div class="input-group-prepend" >
                        <span class="input-group-text"><i class="fas fa-money-bill-wave" style="color:black"></i></span>
                    </div>
                        <input type="text" class="form-control" id="currencybalancepartybalance" readonly>
                    <div class="input-group-append">
                        <span class="input-group-text currency_abbpartybalance"><b>{{ fetchcurrencyabb(1) }}</b></span>
                    </div>

            </div>






      </div>
      <div class="modal-footer">


      </div>
    </div>
  </div>
  </div>
  </form>


  <script>
  $(document).ready (function (){

    var weight_accuracy = {{ (int) $weight_accuracy }};
    var amount_accuracy = {{ (int) $amount_accuracy }};



  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple("#metalbalancepartybalance",null, autonumericweight);



  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple("#currencybalancepartybalance",null, autonumericamount);


  });
</script>
