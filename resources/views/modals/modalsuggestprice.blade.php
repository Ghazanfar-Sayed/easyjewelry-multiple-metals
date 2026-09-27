{{-- Port of modals/modalsuggestprice.php (view only, no POST handler) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="suggestpricemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-calculator fa-3x" style="color:white"></i>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b></b></h3>




        <label>Item</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="flex:1">

                  <select  class="form-control itemsuggestprice" data-width="100%" name="itemsuggestprice" id="itemsuggestprice" autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! getavailableitems(\App\Support\Legacy::branch(), 2) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                  </div>
          </div>

          <br>

          <div class="row">

          <div class="col-md-6">


              <label>Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                            <div class="input-group mb-3">

                              <input type="text" class="form-control gweightsuggestprice" name="gweightsuggestprice" id="gweightsuggestprice" autocomplete="off" readonly>

                              <div class="input-group-append">
                              <div class="input-group-text">
                                <b>g</b>
                              </div>
                              </div>
                              </div>

              </div>

          <div class="col-md-6">


              <label>Unit Making</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                            <div class="input-group mb-3">

                              <input type="text" class="form-control unitmakingsuggestprice" name="unitmakingsuggestprice" id="unitmakingsuggestprice" autocomplete="off" readonly>

                              <div class="input-group-append">
                              <div class="input-group-text">
                                <b>{{ fetchcurrencyabb(1) }}</b>
                              </div>
                              </div>
                              </div>

              </div>
          </div>

          <h5>Dubai Gold Rate</h5>


          <div class="row">




            <div class="col-md-3">

            <label>Metal</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control metalsuggestprice" name="metalsuggestprice" id="metalsuggestprice" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>

            </div>



            <div class="col-md-3">


            <label>Total Making</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control makingsuggestprice" name="makingsuggestprice" id="makingsuggestprice" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>

            </div>

            <div class="col-md-3">


            <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control vatsuggestprice" name="vatsuggestprice" id="vatsuggestprice" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>

            </div>
            <div class="col-md-3">


            <label>Total</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control totalsuggestprice" name="totalsuggestprice" id="totalsuggestprice" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>

            </div>

    </div>

    <h5>Actual Rate</h5>

    <div class="row">

          <div class="col-md-3">

          <label>Metal</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                        <div class="input-group mb-3">

                          <input type="text" class="form-control actualmetalsuggestprice" name="actualmetalsuggestprice" id="actualmetalsuggestprice" autocomplete="off" readonly>

                          <div class="input-group-append">
                          <div class="input-group-text">
                            <b>{{ fetchcurrencyabb(1) }}</b>
                          </div>
                          </div>
                          </div>

          </div>

          <div class="col-md-3">


          <label>Total Making</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                        <div class="input-group mb-3">

                          <input type="text" class="form-control actualmakingsuggestprice" name="actualmakingsuggestprice" id="actualmakingsuggestprice" autocomplete="off" readonly>

                          <div class="input-group-append">
                          <div class="input-group-text">
                            <b>{{ fetchcurrencyabb(1) }}</b>
                          </div>
                          </div>
                          </div>

          </div>
          <div class="col-md-3">


            <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control actualvatsuggestprice" name="actualvatsuggestprice" id="actualvatsuggestprice" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>

            </div>
          <div class="col-md-3">


          <label>Total</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                        <div class="input-group mb-3">

                          <input type="text" class="form-control actualtotalsuggestprice" name="actualtotalsuggestprice" id="actualtotalsuggestprice" autocomplete="off" readonly>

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

      AutoNumeric.multiple(".gweightsuggestprice",null, autonumericweight);




  AutoNumeric.multiple(".metalsuggestprice,.unitmakingsuggestprice,.makingsuggestprice,.vatsuggestprice,.totalsuggestprice",null, autonumericamount);
  AutoNumeric.multiple(".actualmetalsuggestprice,.actualmakingsuggestprice,.actualvatsuggestprice,.actualtotalsuggestprice",null, autonumericamount);



  $(".itemsuggestprice").selectize();
  var grams_per_ounce_rate = {{ $grams_per_ounce_rate }};



         $('.itemsuggestprice').on('change', function() {


            var pid = $(this).val();


            var ptype = 8;
            $.ajax({


                  url:"{{ url('/ajax/ajaxedit') }}",
                  method:"get",
                  data:{id:pid,type:ptype},

                  success:function(data){

                    AutoNumeric.getAutoNumericElement('.gweightsuggestprice').set(data['gweight']);


                    AutoNumeric.getAutoNumericElement('.unitmakingsuggestprice').set(data['unitmaking']);

                    AutoNumeric.getAutoNumericElement('.makingsuggestprice').set(data['unitmaking'] * data['gweight']);
                    AutoNumeric.getAutoNumericElement('.metalsuggestprice').set(  $('#metal_rate').val().replace(/,/g,'') * data['gweight'] );
                    AutoNumeric.getAutoNumericElement('.vatsuggestprice').set( (($('#metal_rate').val().replace(/,/g,'') * data['gweight'] ) + (data['unitmaking'] * data['gweight']))  * 0.05 );
                    AutoNumeric.getAutoNumericElement('.totalsuggestprice').set(  (data['unitmaking'] * data['gweight']) + ($('#metal_rate').val().replace(/,/g,'') * data['gweight']) + ((($('#metal_rate').val().replace(/,/g,'') * data['gweight'] ) + (data['unitmaking'] * data['gweight']))  * 0.05));


                    //AutoNumeric.getAutoNumericElement('.makingsuggestprice').set(data['unitmaking'] * data['gweight']);
                    //AutoNumeric.getAutoNumericElement('.metalsuggestprice').set( ((data['pweight'] / grams_per_ounce_rate)  * ($('#metal_rate').val().replace(/,/g,'') * 31.1035) / 3.674));
                    //AutoNumeric.getAutoNumericElement('.vatsuggestprice').set( ((((data['pweight'] / grams_per_ounce_rate)  * ($('#metal_rate').val().replace(/,/g,'') * 31.1035) / 3.674)) + (data['unitmaking'] * data['gweight']) ) * 0.05 );
                    //AutoNumeric.getAutoNumericElement('.totalsuggestprice').set( ((((data['pweight'] / grams_per_ounce_rate)  * ($('#metal_rate').val().replace(/,/g,'') * 31.1035) / 3.674)) + (data['unitmaking'] * data['gweight'])) + (((((data['pweight'] / grams_per_ounce_rate)  * ($('#metal_rate').val().replace(/,/g,'') * 31.1035) / 3.674)) + (data['unitmaking'] * data['gweight']) ) * 0.05) );


                    AutoNumeric.getAutoNumericElement('.actualmakingsuggestprice').set(data['unitmaking'] * data['gweight']);
                    AutoNumeric.getAutoNumericElement('.actualmetalsuggestprice').set( ((data['pweight'] / grams_per_ounce_rate)  * $('#actual_metal_rate').val().replace(/,/g,'')));


                    AutoNumeric.getAutoNumericElement('.actualvatsuggestprice').set( ((((data['pweight'] / grams_per_ounce_rate)  * ($('#actual_metal_rate').val().replace(/,/g,'')))) + (data['unitmaking'] * data['gweight']) ) * 0.05 );


                    AutoNumeric.getAutoNumericElement('.actualtotalsuggestprice').set( ((((data['pweight'] / grams_per_ounce_rate)  * ($('#actual_metal_rate').val().replace(/,/g,'')))) + (data['unitmaking'] * data['gweight'])) + (((((data['pweight'] / grams_per_ounce_rate)  * ($('#actual_metal_rate').val().replace(/,/g,'')))) + (data['unitmaking'] * data['gweight']) ) * 0.05) );






                  }

              })




          });

          $('#suggestpricemodal').on('hide.bs.modal', function (e) {
            $('.itemsuggestprice').data('selectize').setValue("");
            $('.itemsuggestprice').trigger("change")
          })





       });
  </script>
