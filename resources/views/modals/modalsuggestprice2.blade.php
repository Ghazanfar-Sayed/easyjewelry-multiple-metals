{{-- Port of modals/modalsuggestprice2.php (view only, no POST handler; included globally, #metal_ratesuggestprice2 is driven by the layout's #metal_rate handler) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="suggestpricemodal2" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify success modal-dialog-scrollable" style="max-width:80vw" role="document">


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
                  <input type="text" class="form-control" name="metal_ratesuggestprice2" id="metal_ratesuggestprice2" placeholder="Rate"   autocomplete="off" value="{{ (fetchgoldrate() / 31.1035) * 3.674 * 0.92 }}"  readonly>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>22K g/AED</b></span>
                  </div>
                </div>

                </div>
                              </div>



</br>
</br>


          <div >
          <table id="tablesuggestprice2" class="table table-bordered tablesuggestprice2" >
            <thead >
            <th>Item</th>
              <th>Weight</th>
              <th>Metal ({{ fetchcurrencyabb(1) }})</th>
              <th>Making ({{ fetchcurrencyabb(1) }})</th>
              <th>Making (%)</th>
              <th>Subtotal</th>
              <th>VAT</th>
              <th>Total</th>


              <th>
                  <a  class="btn btn-success btnaddsuggestprice2"  role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
              </th>
            </thead>

            <tbody>
          </tbody>

                  </table>
          </div>
          </br>


          <div class="row">
            <div class="col-md-8"></div>
            <div class="col-md-4">
            <label>Total Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                            <div class="input-group mb-3">

                              <input type="text" class="form-control tweightsuggestprice2" id="tweightsuggestprice2" autocomplete="off" readonly>

                              <div class="input-group-append">
                              <div class="input-group-text">
                                <b>g</b>
                              </div>
                              </div>
                              </div>







            <label>Total Metal</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control tmetalsuggestprice2" id="tmetalsuggestprice2" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>



              <label>Total Making</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control tmakingsuggestprice2"  id="tmakingsuggestprice2" autocomplete="off" readonly>
                            <input type="text" class="form-control tunitmakingsuggestprice2" id="tunitmakingsuggestprice2" autocomplete="off" style="display:none">


                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>








            <label>Subtotal</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                            <div class="input-group mb-3">

            <input type="text" class="form-control tsubtotalsuggestprice2"  id="tsubtotalsuggestprice2" autocomplete="off" readonly>

            <div class="input-group-append">
            <div class="input-group-text">
                <b>{{ fetchcurrencyabb(1) }}</b>
            </div>
            </div>
            </div>





            <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control tvatsuggestprice2" id="tvatsuggestprice2" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>{{ fetchcurrencyabb(1) }}</b>
                            </div>
                            </div>
                            </div>



            <label>Total</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control ttotalsuggestprice2"  id="ttotalsuggestprice2" autocomplete="off" readonly>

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



      const autonumericexchangeratesuggestprice2 = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple("#metal_ratesuggestprice2",null, autonumericexchangeratesuggestprice2);


  AutoNumeric.multiple(".tweightsuggestprice2",null, autonumericweight);
  AutoNumeric.multiple(".tmetalsuggestprice2,.tmakingsuggestprice2,.tsubtotalsuggestprice2,.tvatsuggestprice2,.ttotalsuggestprice2",null, autonumericamount);



  var grams_per_ounce_rate = {{ $grams_per_ounce_rate }};



  var countsuggestprice2  = 0
  $(document).on('click','.btnaddsuggestprice2', function(){

         countsuggestprice2 ++;

            var html='';


            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select  id= "'+countsuggestprice2+'" class="form-control itemsuggestprice2 itemsuggestprice2'+countsuggestprice2+'"   data-width="100%" name="itemsuggestprice2" id="itemsuggestprice2" autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! getavailableitems(\App\Support\Legacy::branch(), 2) !!}</select></td>';
            html+='<td><input type="text"   class="form-control  gweightsuggestprice2 autonumericweightsuggestrow'+countsuggestprice2+' "  autocomplete="off" placeholder="Weight"   readonly ></td>';
            html+='<td><input type="text" class="form-control metalsuggestprice2 autonumericamountsuggestrow'+countsuggestprice2+'" autocomplete="off" placeholder="Metal" readonly ></td>';

            html+='<td><input type="text" class="form-control makingsuggestprice2 autonumericamountsuggestrow'+countsuggestprice2+'" autocomplete="off" placeholder="Making" tabindex="-1"><input type="text" class="form-control unitmakingsuggestprice2"  autocomplete="off" style="display:none" tabindex="-1"></td>';
            html+='<td><input type="text" class="form-control percentagesuggestprice2 autonumericamountsuggestrow'+countsuggestprice2+'" autocomplete="off" placeholder="Percentage" tabindex="-1"></td>';

            html+='<td ><input type="text"   class="form-control subtotalsuggestprice2 autonumericamountsuggestrow'+countsuggestprice2+'" autocomplete="off" placeholder="Subtotal"  readonly ></td>';
            html+='<td ><input type="text"   class="form-control vatsuggestprice2 autonumericamountsuggestrow'+countsuggestprice2+'"  autocomplete="off" placeholder="VAT"   readonly></td>';
            html+='<td ><input type="text"   class="form-control totalsuggestprice2 autonumericamountsuggestrow'+countsuggestprice2+'"  autocomplete="off" placeholder="Total"  readonly ></td>';
            html+='<td><a  class="btn btn-danger btnremovesuggestprice2"  role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a></td>';

            html+='</tr>';

            html+='</tbody>';

            $('#tablesuggestprice2').append(html);
            $('.itemsuggestprice2'+countsuggestprice2).selectize();



            AutoNumeric.multiple(".autonumericweightsuggestrow"+countsuggestprice2,null, autonumericweight);
            AutoNumeric.multiple(".autonumericamountsuggestrow"+countsuggestprice2,null, autonumericamount);


            $('.itemsuggestprice2').on('change', function() {


                var pid = $(this).val();
                var tr = $(this).parent().parent();
                var rowcount = tr.find(".itemsuggestprice2").attr("id");

                var duplicatecount = 0;

                  $(".itemsuggestprice2").each(function () {


                    var thistr=$(this).parent().parent();


                      if($(this).val() == pid ){
                        duplicatecount++;
                      }

                  });

                  if(duplicatecount > 1){
                        $('.itemsuggestprice2'+rowcount).data('selectize').setValue('',false);
                        swal("Please try again !", "Item Already Selected", "error");
                        return;
                  }


                var ptype = 8;
                $.ajax({


                    url:"{{ url('/ajax/ajaxedit') }}",
                    method:"get",
                    data:{id:pid,type:ptype},

                    success:function(data){

                        AutoNumeric.getAutoNumericElement('.gweightsuggestprice2.autonumericweightsuggestrow'+rowcount).set(data['gweight']);

                        tr.find('.unitmakingsuggestprice2').val(data['unitmaking']);



                        AutoNumeric.getAutoNumericElement('.makingsuggestprice2.autonumericamountsuggestrow'+rowcount).set(data['unitmaking'] * data['gweight']);
                        AutoNumeric.getAutoNumericElement('.metalsuggestprice2.autonumericamountsuggestrow'+rowcount).set(  $('#metal_rate').val().replace(/,/g,'') * data['gweight'] );
                        AutoNumeric.getAutoNumericElement('.subtotalsuggestprice2.autonumericamountsuggestrow'+rowcount).set(  ($('#metal_rate').val().replace(/,/g,'') * data['gweight']) + (data['unitmaking'] * data['gweight'])  );

                        AutoNumeric.getAutoNumericElement('.vatsuggestprice2.autonumericamountsuggestrow'+rowcount).set( (($('#metal_rate').val().replace(/,/g,'') * data['gweight'] ) + (data['unitmaking'] * data['gweight']))  * 0.05 );
                        AutoNumeric.getAutoNumericElement('.totalsuggestprice2.autonumericamountsuggestrow'+rowcount).set(  (data['unitmaking'] * data['gweight']) + ($('#metal_rate').val().replace(/,/g,'') * data['gweight']) + ((($('#metal_rate').val().replace(/,/g,'') * data['gweight'] ) + (data['unitmaking'] * data['gweight']))  * 0.05));




                        $('.gweightsuggestprice2').trigger('input')



                    }

                })





    });

    $('.makingsuggestprice2').on('change keyup', function() {

            var tr = $(this).parent().parent();
            var rowcount = tr.find(".itemsuggestprice2").attr("id");


            metal =  Number(tr.find('.metalsuggestprice2').val().replace(/,/g,''));
            making =  Number($(this).val().replace(/,/g,''));

            AutoNumeric.getAutoNumericElement('.subtotalsuggestprice2.autonumericamountsuggestrow'+rowcount).set(metal + making);
            AutoNumeric.getAutoNumericElement('.vatsuggestprice2.autonumericamountsuggestrow'+rowcount).set( ( metal + making ) * 0.05);
            AutoNumeric.getAutoNumericElement('.totalsuggestprice2.autonumericamountsuggestrow'+rowcount).set (( metal + making ) * 0.05 + (metal + making ));

            AutoNumeric.getAutoNumericElement('.percentagesuggestprice2.autonumericamountsuggestrow'+rowcount).set( (making) / (metal) * 100 )


            $('.gweightsuggestprice2').trigger('input')


          });

          $('.percentagesuggestprice2').on('change keyup', function() {

            var tr = $(this).parent().parent();
            var rowcount = tr.find(".itemsuggestprice2").attr("id");

            metal =  Number(tr.find('.metalsuggestprice2').val().replace(/,/g,''));
            making =  Number(tr.find('.makingsuggestprice2').val().replace(/,/g,''));

            AutoNumeric.getAutoNumericElement('.makingsuggestprice2.autonumericamountsuggestrow'+rowcount).set((metal * ($(this).val().replace(/,/g,'') / 100)));





            AutoNumeric.getAutoNumericElement('.subtotalsuggestprice2.autonumericamountsuggestrow'+rowcount).set(metal + making);
            AutoNumeric.getAutoNumericElement('.vatsuggestprice2.autonumericamountsuggestrow'+rowcount).set( ( metal + making ) * 0.05);
            AutoNumeric.getAutoNumericElement('.totalsuggestprice2.autonumericamountsuggestrow'+rowcount).set (( metal + making ) * 0.05 + (metal + making ));



            $('.gweightsuggestprice2').trigger('input')



          });










      });

      $(document).on('click','.btnremovesuggestprice2', function(){

      $(this).closest('tr').remove();
      $('.gweightsuggestprice2').trigger('input')


      })

      function totalcalcsuggestprice2() {



              var tgweight = 0;

              $(".gweightsuggestprice2").each(function () {
                tgweight = Number(tgweight) + Number($(this).val().replace(/,/g,''));
                });



                var tmetal = 0;

              $(".metalsuggestprice2").each(function () {
                tmetal =  Number(tmetal) + Number($(this).val().replace(/,/g,''));
                });


              var tsubtotalmaking = 0;

              $(".makingsuggestprice2").each(function () {
                tsubtotalmaking =  Number(tsubtotalmaking) + Number($(this).val().replace(/,/g,''));
                });

              var tsubtotal = 0;

              $(".subtotalsuggestprice2").each(function () {
                tsubtotal =  Number(tsubtotal) + Number($(this).val().replace(/,/g,''));
                });

              var tvat = 0;

              $(".vatsuggestprice2").each(function () {
                tvat = Number(tvat) + Number($(this).val().replace(/,/g,''));
                });

              var ttotal = 0;

              $(".totalsuggestprice2").each(function () {
                ttotal = Number(ttotal) + Number($(this).val().replace(/,/g,''));
                });





                AutoNumeric.getAutoNumericElement('#tweightsuggestprice2').set(tgweight);
                AutoNumeric.getAutoNumericElement('#tmetalsuggestprice2').set(tmetal);
                AutoNumeric.getAutoNumericElement('#tmakingsuggestprice2').set(tsubtotalmaking);

                AutoNumeric.getAutoNumericElement('#tsubtotalsuggestprice2').set(tsubtotal);
                AutoNumeric.getAutoNumericElement('#tvatsuggestprice2').set(tvat);
                AutoNumeric.getAutoNumericElement('#ttotalsuggestprice2').set(ttotal);




}


$("#tablesuggestprice2").on("input",".gweightsuggestprice2", function(){
    totalcalcsuggestprice2();
});












       });
  </script>
