{{-- Port of modals/modaladdtoshopify.php (POST handler: Modals\ModaladdtoshopifyController) --}}
<form type="action" method="post" action="{{ url('/modals/modaladdtoshopify') }}">
@csrf
<div class="modal fade" id="addtoshopifymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-store fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add To Shopify</b></h3>

        <div class="row">


        <div class="col-md-12">
            <label>SKU</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">
                    <input type="number"   class="form-control skuaddtoshopify" name="skuaddtoshopify" autocomplete="off" placeholder="SKU"  required readonly>
                    <div class="input-group-append">
                    </div>
            </div>

            <br>

        </div>

        <div class="col-md-12">

            <label>Title</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="titleaddtoshopify" id="titleaddtoshopify"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptionaddtoshopify" id="descriptionaddtoshopify"  autocomplete="off" style="height:100px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
          </div>
          <br>



          <div class="col-md-6">
            <label>Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">
                    <input type="number"   class="form-control" name="quantityaddtoshopify" autocomplete="off" placeholder="Quantity"  required readonly value="1">
                    <div class="input-group-append">
                    </div>
            </div>

            <br>

        </div>


          <div class="col-md-6">
            <label>Price</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group" style="flex:1">
                    <input type="text"   class="form-control shopifyprice" name="priceaddtoshopify" autocomplete="off" placeholder="Price"  required>
                    <div class="input-group-append">
                        <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                    </div>
            </div>

            <br>

        </div>


      </div>



      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddtoshopify" name="saveaddtoshopify" value="saveaddtoshopify">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>



  <script>
      $(document).ready (function (){




                var amount_accuracy = {{ (int) $amount_accuracy }};


                const autonumericamount = {
                modifyValueOnWheel: false,
                unformatOnSubmit : true,
                decimalPlaces : amount_accuracy,
              };

            AutoNumeric.multiple(".shopifyprice",null, autonumericamount);





    });
  </script>
