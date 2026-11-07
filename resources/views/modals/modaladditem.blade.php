{{-- Port of modals/modaladditem.php (POST handler: Modals\ModaladditemController) --}}
<form method="post" action="{{ url('/modals/modaladditem') }}">
@csrf
<div class="modal fade" id="additemmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">

    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-gem fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add Item</b></h3>

      <div class="row">
        {{-- App\Support\Metal: required; only a Gold item takes a karat (and its karat rate) --}}
        <div class="col-md-12">

              <label>Metal Type</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                      <div class="input-group mb-3">

                        <select  class="form-control ej-item-metal" name="metaltypeadditem" id="metaltypeadditem" data-karat="#karatadditem" data-fineness="#finenessadditem" autocomplete="off" required>
                            @foreach (\App\Support\Metal::options() as $metalId => $metalName)
                            <option value="{{ $metalId }}" @selected($metalId === \App\Support\Metal::GOLD)>{{ $metalName }}</option>
                            @endforeach
                        </select>

                        <div class="input-group-append">
                        <div class="input-group-text">
                          <span class="fas fa-coins"></span>
                        </div>
                        </div>
                        </div>
        </div>

        <div class="col-md-6">

              <label>Karat</label>   <i class="fas fa-chevron-circle-right ej-karat-required" style="color:red" ></i>
                                      <div class="input-group mb-3">

                        <input type="text" class="form-control" name="karatadditem" id="finenessadditem" maxlength="20" autocomplete="off" placeholder="Fineness, e.g. 925 (optional)" style="display:none" disabled>
                        <select  class="form-control" name="karatadditem" id="karatadditem" autocomplete="off" required>
                            <option value="" selected disabled>Select Karat</option>
                            <option>14</option>
                            <option>18</option>
                            <option>21</option>
                            <option>22</option>
                            <option>24-995</option>
                            <option>24-999</option>
                            <option>24-9999</option>
                        </select>

                        <div class="input-group-append">
                        <div class="input-group-text">
                          <span class="fas fa-tag"></span>
                        </div>
                        </div>
                        </div>
        </div>

        <div class="col-md-6">

                               <label>Item Code</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                              <div class="input-group mb-3">

                              <input type="text" class="form-control" name="itemcodeadditem" id="itemcodeadditem" autocomplete="off" required>

                              <div class="input-group-append">
                                <div class="input-group-text">
                                  <span class="fas fa-barcode"></span>
                                </div>
                              </div>
                            </div>
        </div>

        <div class="col-md-12">

        <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptionadditem" id="descriptionadditem"  autocomplete="off" style="height:100px" required></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
                </div>

        </div>

        <div class="col-md-6">

                               <label>Standard Purity</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                              <div class="input-group mb-3">

                              <input type="text" class="form-control" name="standard_purityadditem" id="standard_purityadditem" autocomplete="off" required>

                              <div class="input-group-append">
                                <div class="input-group-text">
                                  <span class="fas fa-flask"></span>
                                </div>
                              </div>
                            </div>
        </div>

        <div class="col-md-6">

                            <label>Actual Purity</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                          <div class="input-group mb-3">

                            <input type="text" class="form-control" name="actual_purityadditem" id="actual_purityadditem" autocomplete="off" required>

                            <div class="input-group-append">
                            <div class="input-group-text">
                              <span class="fas fa-flask"></span>
                            </div>
                            </div>
                            </div>
        </div>

</div>

<div class="row">

    <div class="col-md-6">

                  <label>Taxable</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                                <div class="input-group mb-3">

                  <select  class="form-control" name="taxableadditem" id="taxableadditem" autocomplete="off" required>
                      <option value="" selected disabled>Select Taxable</option>
                      <option value="1">Taxable</option>
                      <option value="2">Non-Taxable</option>
                  </select>

                  <div class="input-group-append">
                  <div class="input-group-text">
                    <span class="fas fa-receipt"></span>
                  </div>
                  </div>
                  </div>

    </div>

    <div class="col-md-6">

                <label>Barcodeable</label>   <i class="fas fa-chevron-circle-right" style="color:red" ></i>
                              <div class="input-group mb-3">

                <select  class="form-control" name="barcodeableadditem" id="barcodeableadditem" autocomplete="off" required>
                    <option value="" selected disabled>Select Barcodeable</option>
                    <option value="1">Barcodeable</option>
                    <option value="2">Non-Barcodeable</option>
                </select>

                <div class="input-group-append">
                <div class="input-group-text">
                  <span class="fas fa-barcode"></span>
                </div>
                </div>
                </div>

    </div>

    <div class="col-md-6">

                <label>Category</label>
                              <div class="input-group mb-3">

                <select  class="form-control" name="categoryadditem" id="categoryadditem" autocomplete="off">
                    <option value="" selected>No Category</option>
                    @foreach (DB::table('tbl_item_category')->orderBy('name')->get() as $itemcategory)
                    <option value="{{ $itemcategory->id }}">{{ $itemcategory->name }}</option>
                    @endforeach
                </select>

                <div class="input-group-append">
                <div class="input-group-text">
                  <span class="fas fa-folder"></span>
                </div>
                </div>
                </div>

    </div>

    {{-- added after the port: the VAT code sets Taxable --}}
    @include('modals.partials.vat-code-select', ['suffix' => 'additem'])

</div>

      </div>
      <div class="modal-footer">
        <button type="submit" class="btn btn-success btn-flat" style="float: right" name="saveadditem" value="1">Save</button>
      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
$(document).ready (function (){

  var weight_accuracy = {{ (int) $weight_accuracy }};

  const autoNumericOptions= {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy
     };

  AutoNumeric.multiple("#standard_purityadditem,#actual_purityadditem",null, autoNumericOptions);

  // App\Support\Metal (both item modals): a Gold item picks a gold karat, whose karat rate prices
  // it; any other metal takes an optional fineness label instead (e.g. 925) and its purity is typed.
  window.ejItemMetalToggle = function (select, karat) {
    var $select = $(select);
    var gold = Number($select.val()) === {{ \App\Support\Metal::GOLD }};
    var $karat = $($select.data('karat'));
    var $fineness = $($select.data('fineness'));

    $karat.toggle(gold).prop('disabled', !gold).prop('required', gold);
    $fineness.toggle(!gold).prop('disabled', gold);
    $select.closest('.row').find('.ej-karat-required').toggle(gold);

    if (karat !== undefined) {
      $karat.val(gold ? karat : '');
      $fineness.val(gold ? '' : karat);
    }
  };

  $(document).on('change', '.ej-item-metal', function () { window.ejItemMetalToggle(this); });

  $("#karatadditem").on("change", function () {

    var val = $(this).val();

    if(val == "14"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.583);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.583);
      $('#taxableadditem').val(1);
    }else if(val == "18"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.75);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.75);
      $('#taxableadditem').val(1);
    }else if (val == "21"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.875);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.875);
      $('#taxableadditem').val(1);
    }else if (val == "22"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.916);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.916);
      $('#taxableadditem').val(1);
    }else if (val == "24-995"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.995);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.995);
      $('#taxableadditem').val(2);
    }else if (val == "24-999"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.999);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.999);
      $('#taxableadditem').val(2);
    }else if (val == "24-9999"){
      AutoNumeric.getAutoNumericElement('#standard_purityadditem').set(0.9999);
      AutoNumeric.getAutoNumericElement('#actual_purityadditem').set(0.9999);
      $('#taxableadditem').val(2);
    }

});

});
  </script>
