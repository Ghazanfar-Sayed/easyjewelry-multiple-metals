{{-- Port of modals/modalchangelocation.php (POST handler: Modals\ModalchangelocationController) --}}
@php
  // Port of the local getavailablestochangelocation($pdo,$branch) function.
  $availablestochangelocation = '';
  $availablebarcodesquery = DB::table('tbl_item_barcode')->where('available', 0);
  branch_scope($availablebarcodesquery, 'branch', $branch == 0 ? 'branch' : $branch);
  foreach ($availablebarcodesquery->get() as $rowavailablebarcodes) {
      $availablestochangelocation .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.' Item->'.fetchitemcode($rowavailablebarcodes->item_id).' Location-> '.fetchlocationcode($rowavailablebarcodes->location).'</option>';
  }
@endphp
<form type="action" method="post" action="{{ url('/modals/modalchangelocation') }}">
@csrf
<div class="modal fade" id="changelocationmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-map-pin fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/changelocationhistory') }}">History</a>




      <h3 style="text-align:center"><b>Change Location</b></h3>



        <label>Item(s)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="flex:1">

                  <select  class="form-control itemschangelocation" data-width="100%" name="itemschangelocation[]" id="itemschangelocation" multiple="multiple"  autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! $availablestochangelocation !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                  </div>
          </div>

          <br>
          <br>





                  <label>Location</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group" style="flex:1">


                          <select  class="form-control  locationchangelocation" data-width="100%" name="locationchangelocation"   autocomplete="off"   required>
                            <option value="" selected disabled>Select Location</option>
                            {!! fetchselectoption('tbl_location','id','code') !!}
                            <option value="0" >Unspecified</option>

                        </select>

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
          <br>


                   <label>Total Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control totalgweightchangelocation" name="totalgweightchangelocation" id="totalgweightchangelocation" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>g</b>
                            </div>
                            </div>
                            </div>

          <div style="float:right;width:20%" >
          <label>Total Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i></br>

          <div class="input-group mb-3" >


              <input type="text" class="form-control" id="totalcountchangelocation"   readonly>

              <div class="input-group-append">
              <div class="input-group-text">
                <b>Pc(s)</b>
              </div>
              </div>
              </div>

              </div>





    </div>

      <div class="modal-footer">




      <button type="submit" class="btn btn-success btn-flat" id="savechangelocation" name="savechangelocation" value="savechangelocation">Save</button>

      </div>

      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){


         $(".itemschangelocation").selectize();
         $(".locationchangelocation").selectize();

         $('#itemschangelocation').on('change keyup', function() {
        var selectedItems = $(this).find('option:selected').length;
        $('#totalcountchangelocation').val(selectedItems);
      });

       var weight_accuracy = {{ (int) $weight_accuracy }};

       const autonumericweight = {
          modifyValueOnWheel: false,
          unformatOnSubmit : true,
          minimumValue: 0,
          decimalPlaces : weight_accuracy,
        };

         AutoNumeric.multiple(".totalgweightchangelocation",null, autonumericweight);


         $('.itemschangelocation').on('change', function() {

            var pid = $(this).val();


                $.ajax({


                      url:"{{ url('/ajax/ajaxgetbarcodegweight') }}",
                      method:"POST",
                      data:{id:pid},
                      dataType: "json",
                      success:function(data){

                        AutoNumeric.getAutoNumericElement('.totalgweightchangelocation').set(data.total_gweight);




                      }

                  })



          });



       });
  </script>
