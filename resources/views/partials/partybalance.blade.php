{{-- Port of includes/partybalance.php --}}
<div class="col-md-12">
            <div class="input-group mb-3" style="border: 2px red dotted">

                    <div class="input-group-prepend" >
                        <span class="input-group-text"><i class=" fas fa-coins" style="color:black"></i></span>
                    </div>
                        <input type="text" class="form-control" id="metalbalancepartybalance" readonly>
                    <div class="input-group-append">
                        <span class="input-group-text"><b>g</b></span>
                    </div>

                     <div class="input-group-prepend" >
                        <span class="input-group-text"><i class="fas fa-money-bill-wave" style="color:black"></i></span>
                    </div>
                        <input type="text" class="form-control" id="currencybalancepartybalance" readonly>
                    <div class="input-group-append">
                        <span class="input-group-text currency_abbpartybalance"><b>{{ fetchcurrencyabb(1) }}</b></span>
                    </div>

            </div>

</div>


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
