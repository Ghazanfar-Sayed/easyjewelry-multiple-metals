{{-- Port of modals/modalsuggestprice1.php (view only, no POST handler) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="suggestpricemodal1" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-calculator fa-3x" style="color:white">S</i>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <div class="row">

      <div class="col-md-6">
</div>

<div class="col-md-6">
<div class="input-group">
        <input type="text" class="form-control" name="metal_ratesuggestprice1" id="metal_ratesuggestprice1" placeholder="Rate"   autocomplete="off" value="{{ (fetchgoldrate() / 31.1035) * 3.674 * 0.92 }}"  readonly>

        <div class="input-group-append">
          <span class="input-group-text"><b>22K g/AED</b></span>
        </div>
      </div>


</div>


</div>




        <div class="row">

            <div class="col-md-6">

        <label>Item</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="flex:1">

                  <select  class="form-control itemsuggestprice1" data-width="100%" name="itemsuggestprice1" id="itemsuggestprice1" autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! getavailableitems(\App\Support\Legacy::branch(), 2) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                  </div>
          </div>

</div>

<div class="col-md-6">


              <label>Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                            <div class="input-group mb-3">

                              <input type="text" class="form-control gweightsuggestprice1" name="gweightsuggestprice1" id="gweightsuggestprice1" autocomplete="off" readonly>

                              <div class="input-group-append">
                              <div class="input-group-text">
                                <b>g</b>
                              </div>
                              </div>
                              </div>



                              </div>
                              </div>



            <label>Metal</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control metalsuggestprice1" name="metalsuggestprice1" id="metalsuggestprice1" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>



            <div class="row">
              <div class="col-md-8">
              <label>Total Making</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control makingsuggestprice1" name="makingsuggestprice1" id="makingsuggestprice1" autocomplete="off" >
                            <input type="text" class="form-control unitmakingsuggestprice1" name="unitmakingsuggestprice1" id="unitmakingsuggestprice1" autocomplete="off" style="display:none">


                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>
              </div>



              <div class="col-md-4">
              <label>Percentage (%)</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="number" class="form-control percentagesuggestprice1" name="percentagesuggestprice1" id="percentagesuggestprice1" autocomplete="off" >

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>%</b>
                            </div>
                            </div>
                            </div>
              </div>


            </div>


            <label>Subtotal</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                            <div class="input-group mb-3">

            <input type="text" class="form-control subtotalsuggestprice1" name="subtotalsuggestprice1" id="subtotalsuggestprice1" autocomplete="off" readonly>

            <div class="input-group-append">
            <div class="input-group-text">
                <b>{{ fetchcurrencyabb(1) }}</b>
            </div>
            </div>
            </div>





            <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control vatsuggestprice1" name="vatsuggestprice1" id="vatsuggestprice1" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>



            <label>Total</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control totalsuggestprice1" name="totalsuggestprice1" id="totalsuggestprice1" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>



                            </div>

      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){

        var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
        var weight_accuracy = {{ (int) $weight_accuracy }};
      var amount_accuracy = {{ (int) $amount_accuracy }};




  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy     };





  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

      AutoNumeric.multiple(".gweightsuggestprice1",null, autonumericweight);

      const autonumericexchangeratesuggestprice1 = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple("#metal_ratesuggestprice1",null, autonumericexchangeratesuggestprice1);






  AutoNumeric.multiple(".metalsuggestprice1,.makingsuggestprice1,.vatsuggestprice1,.subtotalsuggestprice1,.totalsuggestprice1",null, autonumericamount);



  $(".itemsuggestprice1").selectize();
  var grams_per_ounce_rate = {{ $grams_per_ounce_rate }};



         $('.itemsuggestprice1').on('change', function() {


            var pid = $(this).val();


            var ptype = 8;
            $.ajax({


                  url:"{{ url('/ajax/ajaxedit') }}",
                  method:"get",
                  data:{id:pid,type:ptype},

                  success:function(data){

                    AutoNumeric.getAutoNumericElement('.gweightsuggestprice1').set(data['gweight']);

                    $('.unitmakingsuggestprice1').val(data['unitmaking']);



                    AutoNumeric.getAutoNumericElement('.makingsuggestprice1').set(data['unitmaking'] * data['gweight']);
                    AutoNumeric.getAutoNumericElement('.metalsuggestprice1').set(  $('#metal_rate').val().replace(/,/g,'') * data['gweight'] );
                    AutoNumeric.getAutoNumericElement('.subtotalsuggestprice1').set(  ($('#metal_rate').val().replace(/,/g,'') * data['gweight']) + (data['unitmaking'] * data['gweight'])  );

                    AutoNumeric.getAutoNumericElement('.vatsuggestprice1').set( (($('#metal_rate').val().replace(/,/g,'') * data['gweight'] ) + (data['unitmaking'] * data['gweight']))  * 0.05 );
                    AutoNumeric.getAutoNumericElement('.totalsuggestprice1').set(  (data['unitmaking'] * data['gweight']) + ($('#metal_rate').val().replace(/,/g,'') * data['gweight']) + ((($('#metal_rate').val().replace(/,/g,'') * data['gweight'] ) + (data['unitmaking'] * data['gweight']))  * 0.05));







                  }

              })




          });

          $('#suggestpricemodal1').on('hide.bs.modal', function (e) {
            $('.itemsuggestprice1').data('selectize').setValue("");
            $('.itemsuggestprice1').trigger("change")
          })

          $('.makingsuggestprice1').on('change keyup', function() {
            metal =  Number($('.metalsuggestprice1').val().replace(/,/g,''));
            making =  Number($(this).val().replace(/,/g,''));

            AutoNumeric.getAutoNumericElement('.subtotalsuggestprice1').set(metal + making);
            AutoNumeric.getAutoNumericElement('.vatsuggestprice1').set( ( metal + making ) * 0.05);
            AutoNumeric.getAutoNumericElement('.totalsuggestprice1').set (( metal + making ) * 0.05 + (metal + making ));

            $('.percentagesuggestprice1').val( (making) / (metal) * 100 )




          });

          $('.percentagesuggestprice1').on('change keyup', function() {
            metal =  Number($('.metalsuggestprice1').val().replace(/,/g,''));
            AutoNumeric.getAutoNumericElement('.makingsuggestprice1').set((metal * ($(this).val().replace(/,/g,'') / 100)));

            metal =  Number($('.metalsuggestprice1').val().replace(/,/g,''));
            making =  Number($('.makingsuggestprice1').val().replace(/,/g,''));


            AutoNumeric.getAutoNumericElement('.subtotalsuggestprice1').set(metal + making);
            AutoNumeric.getAutoNumericElement('.vatsuggestprice1').set( ( metal + making ) * 0.05);
            AutoNumeric.getAutoNumericElement('.totalsuggestprice1').set (( metal + making ) * 0.05 + (metal + making ));






          });






       });
  </script>
