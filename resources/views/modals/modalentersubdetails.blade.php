{{-- Port of modals/modalentersubdetails.php (view only; pages push it with @push('modals') and provide $entersubdetailstype and $id) --}}
@php
  $entersubdetailstype = $entersubdetailstype ?? 0;
  $id = $id ?? '';
  $locationoptionssubdetails = fetchselectoption('tbl_location', 'id', 'code');
@endphp
<div class="modal fade" id="entersubdetailsmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true" >

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify  success modal-dialog-scrollable"   role="document" style="max-width:80%" >


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-toolbox fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
    @if ($entersubdetailstype == 1)
      <h3 style="text-align:center"><b>Enter Bill</b></h3>
    @elseif ($entersubdetailstype == 11)
      <h3 style="text-align:center"><b>Edit Bill</b></h3>
    @elseif ($entersubdetailstype == 3)
      <h3 style="text-align:center"><b>Exchange Metal</b></h3>
    @elseif ($entersubdetailstype == 33)
      <h3 style="text-align:center"><b>Edit Exchange Metal</b></h3>
    @elseif ($entersubdetailstype == 4)
      <h3 style="text-align:center"><b>Open Metal</b></h3>
    @elseif ($entersubdetailstype == 44)
      <h3 style="text-align:center"><b>Edit Opening</b></h3>
    @elseif ($entersubdetailstype == 7)
      <h3 style="text-align:center"><b>Enter Sales Return Credit Note</b></h3>
    @elseif ($entersubdetailstype == 77)
      <h3 style="text-align:center"><b>Edit Sales Return Credit Note</b></h3>
    @endif

      <br>
      <br>

      <table id="subdetailstable" class="table table-bordered">
          <thead>
            <th>#</th>
            <th>Barcode</th>
            <th>Item Code</th>
            <th>G.Weight (g)</th>
            <th>G.Weight Tag (g)</th>
            {{-- a purchase bill's pieces carry their own stones (App\Support\BillStones) --}}
            @if (in_array((int) $entersubdetailstype, [1, 11], true))
            <th>Stone Wt (g)</th>
            @endif
            <th>Remarks</th>
            <th>Location</th>

            <th></th>


          </thead>

        </table>



      </div>
      <div class="modal-footer">

    @if ($entersubdetailstype == 1)
      <button type="submit" class="btn btn-success btn-flat" id="saveenterbill" name="saveenterbill" value="saveenterbill">Save</button>
    @elseif ($entersubdetailstype == 11)
      <button type="submit" class="btn btn-success btn-flat" id="saveeditbill" name="saveeditbill" value="saveeditbill">Save</button>
    @elseif ($entersubdetailstype == 3)
      {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew); pages/exchangemetal.blade.php clicks the one chosen in its footer --}}
      @include('partials.save-buttons', ['name' => 'saveexchangemetal', 'value' => 'saveexchangemetal', 'id' => 'saveexchangemetal', 'style' => ''])
    @elseif ($entersubdetailstype == 33)
      <button type="submit" class="btn btn-success btn-flat" id="saveeditexchangemetal" name="saveeditexchangemetal" value="saveeditexchangemetal">Save</button>
    @elseif ($entersubdetailstype == 4)
      <button type="submit" class="btn btn-success btn-flat" id="saveopenmetal" name="saveopenmetal" value="saveopenmetal">Save</button>
    @elseif ($entersubdetailstype == 44)
      <button type="submit" class="btn btn-success btn-flat" id="saveeditopenning" name="saveeditopenning" value="saveeditopenning">Save</button>
    @elseif ($entersubdetailstype == 7)
      <button type="submit" class="btn btn-success btn-flat" id="saveentersalesreturn" name="saveentersalesreturn" value="saveentersalesreturn">Save</button>
    @elseif ($entersubdetailstype == 77)
      <button type="submit" class="btn btn-success btn-flat" id="saveeditsalesreturn" name="saveeditsalesreturn" value="saveeditsalesreturn">Save</button>
    @endif


      </div>
    </div>
  </div>
  </div>


  <script>
    $(document).ready (function (){




      var weight_accuracy = {{ (int) $weight_accuracy }};
      var entersubdetailstype = {{ (int) $entersubdetailstype }};
      var inid = "{{ $id }}";
      // a purchase bill (Enter / Edit Bill): every piece row posts its stone weight, dstoneweight[] (App\Support\BillStones)
      var billstones = (entersubdetailstype == 1 || entersubdetailstype == 11);
      var stonecell = function (value, extra) {
        return billstones ? '<td><input type="text" class="form-control dstoneweight autonumericweightsubdetailrow'+countrowtypes+'" name="dstoneweight[]" autocomplete="off" placeholder="Stone Wt (g)" value="'+(value === undefined || value === null ? '' : value)+'" '+(extra || '')+'></td>' : '';
      };
      var stonetotalcell = function (tbody) {
        return billstones ? '<td><input type="text" class="form-control totaleachrowstone autonumericweightsubdetailrow'+countrowtypes+'" autocomplete="off" readonly><small class="text-muted">Line stones '+(tbody.find('.pstoneweight').val() || '0')+' g</small></td>' : '';
      };
      var sumstones = function () {
        var tbody = $(this).closest('tbody');
        var val = 0;
        tbody.find('.dstoneweight').each(function () { val += window.ejNum($(this).val()); });
        var total = tbody.find('.totaleachrowstone');
        if (total.length) {
          AutoNumeric.getAutoNumericElement(total[0]).set(val);
        }
      };
      $(document).on('change keyup', '#subdetailstable .dstoneweight', sumstones);

      var buttontodisable = "";
      var disablecount = 0;


        if (entersubdetailstype == 11){
              buttontodisable = $('#saveeditbill');
        }else if (entersubdetailstype == 33){
              buttontodisable = $('#saveeditexchangemetal');
        } else if(entersubdetailstype == 44){
              buttontodisable = $('#saveeditopenning');

        }else if(entersubdetailstype == 55){
              buttontodisable = $('#saveeditsalesreturn');

        }

      const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

      $('#nextopenentersubdetails').on('click', function() {


              if(entersubdetailstype == 1 || entersubdetailstype == 3 || entersubdetailstype == 4 || entersubdetailstype == 5 ){

                countrowtypes = 0;

                  $(".pqty").each(function () {


                        if ($(this).val() == ""){
                                return;
                        }

                          countrowtypes++;

                          var tbody = $(this).parent().parent().parent();
                          var detailcount  = 0;
                          var html='';

                        if (tbody.find(".pbarcodeable").val() == 2){
                                return;
                        }

                        if (entersubdetailstype == 3 || entersubdetailstype == 33  ){



                          if (Number(tbody.find(".pid").val()) != Number(tbody.find(".pidreal").val())){
                                return;
                          }


                        }


                          for (let i = 0; i < $(this).val(); i++) {

                                detailcount ++;



                                if(i == 0){
                                  html+='<tbody>';
                                }

                                html+='<tr>';
                                html+='<td><input type="text" class="form-control countrowtypes" name="countrowtypes[]"  value="'+(countrowtypes - 1)+'" tabindex="-1" style="display:none" readonly><input type="text" class="form-control dcount" name="dcount[]"  value="'+detailcount+'" tabindex="-1" readonly></td>';
                                html+='<td><input name="did[]" style="display:none"   value="">  <input class="form-control" name="dbarcode[]"   value="NEW" tabindex="-1" readonly></td>';

                                html+='<td><input type="text"   class="form-control dproductid" name="dproductid[]" style="display:none" value="'+tbody.find(".pid").val()+'" readonly><input type="text"   class="form-control dproductcode" name="dproductcode[]" value="'+tbody.find(".pid option:selected").text()+'" tabindex="-1"  readonly></td>';
                                html+='<td><input type="text"   class="form-control dgweight autonumericweightsubdetailrow'+countrowtypes+'" name="dgweight[]" autocomplete="off" placeholder="Gross Weight (g)" ></td>';
                                html+='<td><input type="text"   class="form-control dgweighttag'+detailcount+' autonumericweightsubdetailrow'+countrowtypes+'" name="dgweighttag[]" autocomplete="off" placeholder="Gross Weight (g)" ></td>';
                                html+=stonecell('');
                                html+='<td><input type="text"   class="form-control dremarks" name="dremarks[]" autocomplete="off" placeholder="Remarks" ></td>';
                                html+= '<td> <select  class="form-control dlocation" name="dlocation[]"  readonly style="pointer-events:none" tabindex="-1"><option value="0" selected>Select Location</option>{!! $locationoptionssubdetails !!}</select></td>';

                                html += '<td></td>';

                                html+='</tr>';

                                if ( i + 1 == $(this).val() ){

                                    html+='<tr>';
                                    html+='<td></td><td></td><td>';
                                    html+='<div class="input-group">';
                                    html+='<input type="text" class="form-control autonumericweightsubdetailrow'+countrowtypes+'" autocomplete="off" value="'+tbody.find(".pgweight").val()+'"  readonly>';
                                    html+='<div class="input-group-append">';
                                    html+='<span class="input-group-text"><b>g</b></span>';
                                    html+='</div>';
                                    html+='</div>';
                                    html+='</td><td>';
                                    html+='<div class="input-group" >';
                                    html+='<input type="text" id="'+countrowtypes+'" class="form-control totaleachrowgeweight autonumericweightsubdetailrow'+countrowtypes+'" autocomplete="off"  readonly>';
                                    html+='<div class="input-group-append">';
                                    html+='<span class="input-group-text"><b>g</b></span>';
                                    html+='</div>';
                                    html+='</div>';
                                    html+='</td>';
                                    html+='<td></td>';
                                    html+=stonetotalcell(tbody);
                                    html+='<td></td>';
                                    html+='<td></td>';
                                    html += '<td></td>';


                                    html+='</tr>';
                                    html+='</tbody>';

                                  $('#subdetailstable').append(html);
                                  AutoNumeric.multiple(".autonumericweightsubdetailrow"+countrowtypes,null, autonumericweight);
                                  if($(this).val() == 1){
                                    AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+countrowtypes+'.dgweight').set(tbody.find(".pgweight").val().replace(/,/g,''));

                                    AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+countrowtypes+'.dgweighttag'+detailcount).set(tbody.find(".pgweight").val().replace(/,/g,''));
                                    if (billstones) {
                                      AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+countrowtypes+'.dstoneweight').set(window.ejNum(tbody.find('.pstoneweight').val()));
                                    }
                                  }
                                }


                          }








                          $(".dgweight").on("change keyup", function () {

                              var tbody = $(this).parent().parent().parent();
                              var getcountrowtypes = tbody.find(".totaleachrowgeweight").attr("id");

                              var td = $(this).parent().parent();
                              var getdetailcount = td.find('.dcount').val();


                              AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+getcountrowtypes+'.dgweighttag'+getdetailcount).set($(this).val().replace(/,/g,''));

                              var val = 0;

                              tbody.find('.dgweight').each(function () {
                                  val = Number(val) +  Number ( $(this).val().replace(/,/g,'') );
                              });



                              AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+getcountrowtypes+'.totaleachrowgeweight').set(val);

                              });

                              $('.autonumericweightsubdetailrow'+countrowtypes+'.dgweight').trigger("change");
                              $('.autonumericweightsubdetailrow'+countrowtypes+'.dstoneweight').first().trigger("change");








                  });


              }else{


                countrowtypes = 0;

                  $(".pqty").each(function () {




                   var  userSpecifiedQuantity = $(this).val()


                        if ($(this).val() == ""){
                                return;
                        }

                          countrowtypes++;

                          var tbody = $(this).parent().parent().parent();
                          var detailcount  = 0;
                          var html='';

                        if (tbody.find(".pbarcodeable").val() == 2){
                                return;
                        }

                        if (entersubdetailstype == 3 || entersubdetailstype == 33  ){



                          if (Number(tbody.find(".pid").val()) != Number(tbody.find(".pidreal").val())){
                                return;
                          }


                        }



                        $.ajax({
                        url: '{{ url('/ajax/ajaxfetchbarcodedetails') }}', // Your PHP file for fetching barcode data
                        type: 'POST',
                         async: false,
                        data: { intype: parseInt(entersubdetailstype.toString().charAt(0), 10)  ,inid: inid ,indetailsid: tbody.find(".pindetailsid").val() },
                        success: function(response) {

                          // The legacy endpoint echoed JSON as text; the Laravel one returns application/json,
                          // which jQuery has already parsed.
                          var data = (typeof response === 'string') ? JSON.parse(response) : response;
                          var btndelete = "";


                          var dataCount = data.length;  // The number of rows fetched from the database

                          if(dataCount > userSpecifiedQuantity){

                          buttontodisable.attr("disabled","disabled");
                          disablecount++;


                          }


                          for (let i = 0; i < Math.max(dataCount, userSpecifiedQuantity) ; i++) {

                            detailcount ++;





                            if(i == 0){
                                  html+='<tbody>';
                            }

                            if (i < dataCount) {
                              var item = data[i]; // Retrieve row from fetched data
                              var notavailablereadonly  = "readonly";

                              if(item.available == 0 && item.layaway == 0 && item.soldtoshopify == 0){
                                 notavailablereadonly  = "";

                              }

                            if(dataCount > userSpecifiedQuantity){



                            if(notavailablereadonly == "readonly"){
                              btndelete = '<a  class="btn btn-danger btndelete" name="delete" role="button" style="width:100%;height:100%" disabled><i class="fas fa-trash"></i>';

                            }else{
                              btndelete = '<a  class="btn btn-danger btndelete" name="delete" role="button" style="width:100%;height:100%" ><i class="fas fa-trash"></i>';

                            }
                          }





                              html+='<tr>';
                                html+='<td><input type="text" class="form-control countrowtypes" name="countrowtypes[]"  value="'+(countrowtypes - 1)+'" tabindex="-1" style="display:none" readonly><input type="text" class="form-control dcount" name="dcount[]"  value="'+detailcount+'" tabindex="-1" readonly></td>';
                                html+='<td><input name="did[]" style="display:none"   value="'+item.id+'">  <input class="form-control" name="dbarcode[]"   value="'+item.barcode+'" tabindex="-1" readonly></td>';

                                html+='<td><input type="text"   class="form-control dproductid" name="dproductid[]" style="display:none" value="'+tbody.find(".pid").val()+'" readonly><input type="text"   class="form-control dproductcode" name="dproductcode[]" value="'+tbody.find(".pid option:selected").text()+'" tabindex="-1"  readonly></td>';

                                html+='<td><input type="text"   class="form-control dgweight autonumericweightsubdetailrow'+countrowtypes+'" name="dgweight[]" autocomplete="off" placeholder="Gross Weight (g)" value="'+item.gweight+'" '+notavailablereadonly+'></td>';
                                html+='<td><input type="text"   class="form-control dgweighttag'+detailcount+' autonumericweightsubdetailrow'+countrowtypes+'" name="dgweighttag[]" autocomplete="off" placeholder="Gross Weight (g)"  value="'+item.gweighttag+'" '+notavailablereadonly+'></td>';
                                html+=stonecell(item.stone_weight !== undefined ? item.stone_weight : ((window.ejPieceStones || {})[item.id] || 0), notavailablereadonly);
                                html+='<td><input type="text"   class="form-control dremarks" name="dremarks[]" autocomplete="off" placeholder="Remarks"  value="'+item.remarks+'" '+notavailablereadonly+'></td>';
                                html+= '<td> <select  class="form-control dlocation dlocation'+detailcount+'d'+countrowtypes+'" name="dlocation[]"  ><option value="0" selected>Select Location</option>';
                                if(item.location != 0){
                                  html +='<option value="'+item.location+'" selected>'+item.code+'</option>';
                                }

                                html +='{!! $locationoptionssubdetails !!}</select></td>';

                                html += '<td>'+btndelete+'<input style="display:none" name="dnotavailable[]" value="'+notavailablereadonly+'"></td>';


                                html+='</tr>';


                            }else{
                              html+='<tr>';
                                html+='<td><input type="text" class="form-control countrowtypes" name="countrowtypes[]"  value="'+(countrowtypes - 1)+'" tabindex="-1" style="display:none" readonly><input type="text" class="form-control dcount" name="dcount[]"  value="'+detailcount+'" tabindex="-1" readonly></td>';
                                html+='<td><input name="did[]" style="display:none"   value="">  <input class="form-control" name="dbarcode[]"   value="NEW" tabindex="-1" readonly></td>';

                                html+='<td><input type="text"   class="form-control dproductid" name="dproductid[]" style="display:none" value="'+tbody.find(".pid").val()+'" readonly><input type="text"   class="form-control dproductcode" name="dproductcode[]" value="'+tbody.find(".pid option:selected").text()+'" tabindex="-1"  readonly></td>';

                                html+='<td><input type="text"   class="form-control dgweight autonumericweightsubdetailrow'+countrowtypes+'" name="dgweight[]" autocomplete="off" placeholder="Gross Weight (g)" ></td>';
                                html+='<td><input type="text"   class="form-control dgweighttag'+detailcount+' autonumericweightsubdetailrow'+countrowtypes+'" name="dgweighttag[]" autocomplete="off" placeholder="Gross Weight (g)" ></td>';
                                html+=stonecell('');
                                html+='<td><input type="text"   class="form-control dremarks" name="dremarks[]" autocomplete="off" placeholder="Remarks" ></td>';
                                html+= '<td> <select  class="form-control dlocation" name="dlocation[]"  ><option value="0" selected>Select Location</option>{!! $locationoptionssubdetails !!}</select></td>';

                                // keeps dnotavailable[] index-aligned with dproductid[]/dgweight[]... (existing rows post one each)
                                html += '<td><input style="display:none" name="dnotavailable[]" value=""></td>';
                                html+='</tr>';
                            }


                            if (i + 1 == Math.max(dataCount, userSpecifiedQuantity)) {

                              html+='<tr>';
                                    html+='<td></td><td></td><td>';
                                    html+='<div class="input-group">';
                                    html+='<input type="text" class="form-control autonumericweightsubdetailrow'+countrowtypes+'" autocomplete="off" value="'+tbody.find(".pgweight").val()+'"  readonly>';
                                    html+='<div class="input-group-append">';
                                    html+='<span class="input-group-text"><b>g</b></span>';
                                    html+='</div>';
                                    html+='</div>';
                                    html+='</td><td>';
                                    html+='<div class="input-group" >';
                                    html+='<input type="text" id="'+countrowtypes+'" class="form-control totaleachrowgeweight autonumericweightsubdetailrow'+countrowtypes+'" autocomplete="off"  readonly>';
                                    html+='<div class="input-group-append">';
                                    html+='<span class="input-group-text"><b>g</b></span>';
                                    html+='</div>';
                                    html+='</div>';
                                    html+='</td>';
                                    html+='<td></td>';
                                    html+=stonetotalcell(tbody);
                                    html+='<td></td>';
                                    html+='<td><input style="display:none"  value="'+userSpecifiedQuantity+'" class="userSpecifiedQuantity"/></td>';

                                    html+='</tr>';
                                    html+='</tbody>';

                                  $('#subdetailstable').append(html);
                                  AutoNumeric.multiple(".autonumericweightsubdetailrow"+countrowtypes,null, autonumericweight);

                            }


                          }


                        }

                        });

                        $(".dgweight").on("change keyup", function () {

                          var tbody = $(this).parent().parent().parent();
                          var getcountrowtypes = tbody.find(".totaleachrowgeweight").attr("id");

                          var td = $(this).parent().parent();
                          var getdetailcount = td.find('.dcount').val();


                          AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+getcountrowtypes+'.dgweighttag'+getdetailcount).set($(this).val().replace(/,/g,''));

                          var val = 0;

                          tbody.find('.dgweight').each(function () {
                              val = Number(val) +  Number ( $(this).val().replace(/,/g,'') );
                          });



                          AutoNumeric.getAutoNumericElement('.autonumericweightsubdetailrow'+getcountrowtypes+'.totaleachrowgeweight').set(val);

                          });

                          $('.autonumericweightsubdetailrow'+countrowtypes+'.dgweight').trigger("change");
                          $('.autonumericweightsubdetailrow'+countrowtypes+'.dstoneweight').first().trigger("change");

                          $(document).on('click','.btndelete', function(){

                            var tbody = $(this).parent().parent().parent();
                            $(this).closest('tr').remove();




                            if(tbody.find(".userSpecifiedQuantity").val() == tbody.find('tr').length - 1 ){
                              tbody.find('.btndelete').attr("disabled", "disabled");
                              disablecount--;


                              if(disablecount == 0){
                                buttontodisable.attr("disabled",false);

                              }

                            }

                          });








                  });

              }




       });



       $("#entersubdetailsmodal").on("hidden.bs.modal", function () {
             $('#subdetailstable > tbody').remove();
        });



    });
  </script>
