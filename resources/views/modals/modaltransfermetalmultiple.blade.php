{{-- Port of modals/modaltransfermetalmultiple.php (POST handler: Modals\ModaltransfermetalmultipleController).
     The barcodes of the logged-in user's branch(es), as the legacy $_SESSION['branch']: a page's own $branch
     (the stock page of one branch, a document) must not narrow them. --}}
<form type="action" method="post" action="{{ url('/modals/modaltransfermetalmultiple') }}">
@csrf
<div class="modal fade" id="transfermetalmultiplemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-exchange-alt fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Multiple Transfer Metal</b></h3>


      <div class="row">
      <div class="col-md-6">

        <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="transfermetalmultipledate" id="transfermetalmultipledate"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
    </div>

          <div class="col-md-6">

<label>To</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
      <div class="input-group" style="flex:1">

        <select  class="form-control tobranchtransfermetalmultiple" data-width="100%" name="tobranchtransfermetalmultiple" id="tobranchtransfermetalmultiple" autocomplete="off"   required><option value="" disabled selected>To</option>{!! fetchselectoption('tbl_branch','id','name') !!}</select>

</div>

</div>

    </div>



        <label>Item</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="flex:1">

                  <select  class="form-control itemdetailsidtransfermetalmultiple" multiple="multiple" data-width="100%" name="itemdetailsidtransfermetalmultiple[]" id="itemdetailsidtransfermetalmultiple" autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>{!! getavailableitems(\App\Support\Legacy::branch(), 2) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                  </div>
          </div>
              </br>





    </br></br></br></br></br></br></br></br>

             <label>Total Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control totalgweighttransfermetalmultiple" name="totalgweighttransfermetalmultiple" id="totalgweighttransfermetalmultiple" autocomplete="off" readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>g</b>
                            </div>
                            </div>
                            </div>




</div>
      <div class="modal-footer">

      {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew) in place of the legacy Save --}}
      @include('partials.save-buttons', ['name' => 'savetransfermetalmultiple', 'value' => 'savetransfermetalmultiple', 'id' => 'savetransfermetalmultiple', 'style' => ''])

      </div>

      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){

        $('#transfermetalmultipledate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());

       var weight_accuracy = {{ (int) $weight_accuracy }};

       const autonumericweight = {
          modifyValueOnWheel: false,
          unformatOnSubmit : true,
          minimumValue: 0,
          decimalPlaces : weight_accuracy,
        };

         AutoNumeric.multiple(".totalgweighttransfermetalmultiple",null, autonumericweight);

         $(".itemdetailsidtransfermetalmultiple").selectize();

         @if (session(\App\Http\Controllers\Modals\ModaltransfermetalController::REOPEN) === 'transfermetalmultiplemodal')
         // PORT-ERA ADDITION: Save & New (ModaltransfermetalmultipleController) — the pop-up again, empty, for the next barcodes
         $('#transfermetalmultiplemodal').modal({backdrop: 'static', keyboard: false});
         @endif

         $('.itemdetailsidtransfermetalmultiple').on('change', function() {

            var pid = $(this).val();


                $.ajax({


                      url:"{{ url('/ajax/ajaxgetbarcodegweight') }}",
                      method:"POST",
                      data:{id:pid},
                      dataType: "json",
                      success:function(data){

                        AutoNumeric.getAutoNumericElement('.totalgweighttransfermetalmultiple').set(data.total_gweight);




                      }

                  })



          });






       });
  </script>
