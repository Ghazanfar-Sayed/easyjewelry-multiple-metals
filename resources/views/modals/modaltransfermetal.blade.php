{{-- Port of modals/modaltransfermetal.php (POST handler: Modals\ModaltransfermetalController) --}}
<form type="action" method="post" action="{{ url('/modals/modaltransfermetal') }}">
@csrf
<div class="modal fade" id="transfermetlamodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Transfer Metal</b></h3>

        <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="transfermetaldate" id="transfermetaldate"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>


        <label>Item</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="flex:1">

                  <select  class="form-control itemdetailsidtransfermetal" data-width="100%" name="itemdetailsidtransfermetal" id="itemdetailsidtransfermetal" autocomplete="off"   required><option value="" disabled selected>Select Barcode</option>@foreach (\App\Filament\Support\LegacyOptions::nonBarcodeItems() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                  </div>
          </div>

          <br>

          <div class="row">
            <div class="col-md-3">

            <label>Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control quantitytransfermetal" name="quantitytransfermetal" id="quantitytransfermetal" autocomplete="off" required>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>Pcs</b>
                            </div>
                            </div>
                            </div>

            </div>
            <div class="col-md-3">

            <label>Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control gweighttransfermetal" name="gweighttransfermetal" id="gweighttransfermetal" autocomplete="off" required>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>g</b>
                            </div>
                            </div>
                            </div>

            </div>
            <div class="col-md-3">

                <label>Actual Purity</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control puritytransfermetal" name="puritytransfermetal" id="puritytransfermetal" autocomplete="off" required>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <span class="fas fa-flask"></span>
                            </div>
                            </div>
                            </div>

            </div>
            <div class="col-md-3">

                <label>Pure Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control  pweighttransfermetal" name="pweighttransfermetal" id="pweighttransfermetal" autocomplete="off" required readonly>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <b>g</b>
                            </div>
                            </div>
                            </div>

            </div>
          </div>

          <br>

          <div class="row">

          <div class="col-md-6">

                  <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group" style="flex:1">

                          <input name="frombranchtransfermetal" id="frombranchtransfermetal" class="frombranchtransfermetal" style="display:none;" />

                          <select  class="form-control  selectfromtransfermetal" data-width="100%"   autocomplete="off"   required>
                            <option value="" disabled selected>Form</option>
                            {{-- legacy $_SESSION['branch']: a page's own $branch must not decide this --}}
                            @if (\App\Support\Legacy::branch() === 0)
                              {!! fetchselectoption('tbl_branch','id','name') !!}
                            @else
                              <option value="{{ \App\Support\Legacy::branch() }}" selected>{{ fetchbranchname(\App\Support\Legacy::branch()) }}</option>
                            @endif

                        </select>

                  </div>

          </div>

          <div class="col-md-6">

                <label>To</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group" style="flex:1">

                        <select  class="form-control tobranchtransfermetal" data-width="100%" name="tobranchtransfermetal" id="tobranchtransfermetal" autocomplete="off"   required><option value="" disabled selected>To</option>{!! fetchselectoption('tbl_branch','id','name') !!}</select>

                </div>

        </div>


      <input style="display:none;" name="typetransfermetal" class="typetransfermetal" id="typetransfermetal">
      <input style="display:none;" name="itemidtransfermetal" class="itemidtransfermetal" id="itemidtransfermetal">

    </div>

</div>
      <div class="modal-footer">

      {{-- PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew) in place of the legacy Save --}}
      @include('partials.save-buttons', ['name' => 'savetransfermetal', 'value' => 'savetransfermetal', 'id' => 'savetransfermetal', 'style' => ''])

      </div>

      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){

        $('#transfermetaldate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());

        var weight_accuracy = {{ (int) $weight_accuracy }};

        const autonumeric= {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : 0
     };

  AutoNumeric.multiple(".quantitytransfermetal",null, autonumeric);


      const autonumericweight = {
          modifyValueOnWheel: false,
          unformatOnSubmit : true,
          minimumValue: 0,
          decimalPlaces : weight_accuracy,
        };

      AutoNumeric.multiple(".gweighttransfermetal,.puritytransfermetal,.pweighttransfermetal",null, autonumericweight);

         // Like the Filament page: non-barcode items (*code*) are always listed and the available
         // barcodes are searched on the server (first 50 matches), so neither gets cut off by
         // selectize's option limit.
         $(".itemdetailsidtransfermetal").selectize({
            valueField: 'value',
            labelField: 'text',
            searchField: 'text',
            preload: 'focus',
            load: function (query, callback) {
              $.ajax({
                url: "{{ url('/ajax/ajaxsearchtransferitems') }}",
                method: "get",
                data: {q: query},
                success: function (data) { callback(data); },
                error: function () { callback(); }
              });
            }
         });


         $('.itemdetailsidtransfermetal').on('change', function() {


            var pid = $(this).val();

              if (!pid) {
                return;
              }

              // non-barcode items are "00<item id>"; barcode ids never start with 0
              if (String(pid).indexOf('00') === 0) {

                var ptype = 7;
                $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype},
                      success:function(data){
                        $('.typetransfermetal').val(2);
                        $('.itemidtransfermetal').val(data['id']);
                        AutoNumeric.getAutoNumericElement('.puritytransfermetal').set(data['actual_purity']);

                        AutoNumeric.getAutoNumericElement('.quantitytransfermetal').set("");
                        AutoNumeric.getAutoNumericElement('.gweighttransfermetal,.pweighttransfermetal').set("");
                        $('.gweighttransfermetal,.puritytransfermetal').change();
                        $('.selectfromtransfermetal,.frombranchtransfermetal,.tobranchtransfermetal').val("")
                        $('.selectfromtransfermetal').attr("disabled",false);
                        $('.quantitytransfermetal,.puritytransfermetal,.gweighttransfermetal').attr("readonly",false);
                        $('.quantitytransfermetal,.puritytransfermetal,.gweighttransfermetal,.pweighttransfermetal').attr("required",true);


                      }

                  })

              }else{

                var ptype = 8;
                $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype},
                      success:function(data){
                        $('.typetransfermetal').val(1);
                        $('.itemidtransfermetal').val(data['item_id']);
                        $('.frombranchtransfermetal,.selectfromtransfermetal').val(data['branch']);
                        $('.selectfromtransfermetal').attr("disabled",true);



                        AutoNumeric.getAutoNumericElement('.quantitytransfermetal').set(1);
                        AutoNumeric.getAutoNumericElement('.puritytransfermetal').set(data['purity']);
                        AutoNumeric.getAutoNumericElement('.gweighttransfermetal').set(data['gweight']);
                        AutoNumeric.getAutoNumericElement('.pweighttransfermetal').set(data['pweight']);
                        $('.tobranchtransfermetal').val("");
                        $('.quantitytransfermetal,.puritytransfermetal,.gweighttransfermetal').attr("readonly",true);
                        $('.quantitytransfermetal,.puritytransfermetal,.gweighttransfermetal,.pweighttransfermetal').attr("required",false);
                        $('.frombranchtransfermetal,.tobranchtransfermetal').change();
                      }

                  })
              }



          });

          $('.frombranchtransfermetal,.tobranchtransfermetal').on('change', function() {

              // both Save buttons (partials/save-buttons)
              if ( $('.frombranchtransfermetal').val() != $('.tobranchtransfermetal').val() ){
                  $('.save-buttons-savetransfermetal').attr("disabled",false);
              }else{
                $('.save-buttons-savetransfermetal').attr("disabled","disabled");
              }

          });

          $('.selectfromtransfermetal').on('change', function() {
              $('.frombranchtransfermetal').val($(this).val());
          });

          $('.puritytransfermetal,.gweighttransfermetal').on('change keyup', function() {
            val = Number ($('.puritytransfermetal').val().replace(/,/g,'')) * Number ($('.gweighttransfermetal').val().replace(/,/g,''));
            AutoNumeric.getAutoNumericElement('.pweighttransfermetal').set(val);

         });

          @if (session(\App\Http\Controllers\Modals\ModaltransfermetalController::REOPEN) === 'transfermetlamodal')
          // PORT-ERA ADDITION: Save & New (ModaltransfermetalController) — the pop-up again, empty, for the next transfer
          $('#transfermetlamodal').modal({backdrop: 'static', keyboard: false});
          @endif

       });
  </script>
