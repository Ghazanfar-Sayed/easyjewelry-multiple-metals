{{-- Port of modals/modalshopifypricechange.php (view only; navigates to /shopifypricechange?22=&21=&18=) --}}
<form type="action" method="post">
@csrf
<div class="modal fade" id="shopifypricechangemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-store fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>

      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Shopify Price Change</b></h3>
        <br><br>

        <div class="row">

        <div class="col-md-4">

        <label>22K</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                    <div class="input-group" style="flex:1">
                    <input type="text"   class="form-control shopifychangepricevalue22" id="shopifychangepricevalue22"  autocomplete="off" placeholder="Rate (g/AED)"    required>
                    <div class="input-group-append">
                    <span class="input-group-text"><b>g/AED</b></span>
                    </div>

          </div>

</div>

<div class="col-md-4">

<label>21K</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

            <div class="input-group" style="flex:1">
            <input type="text"   class="form-control shopifychangepricevalue21" id="shopifychangepricevalue21"  autocomplete="off" placeholder="Rate (g/AED)"    required>
            <div class="input-group-append">
            <span class="input-group-text"><b>g/AED</b></span>
            </div>

  </div>

</div>

<div class="col-md-4">

<label>18K</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

            <div class="input-group" style="flex:1">
            <input type="text"   class="form-control shopifychangepricevalue18" id="shopifychangepricevalue18"  autocomplete="off" placeholder="Rate (g/AED)"    required>
            <div class="input-group-append">
            <span class="input-group-text"><b>g/AED</b></span>
            </div>

  </div>

</div>
</div>


      </div>
      <div class="modal-footer">

      <button  type="button" class="btn btn-success btn-flat" id="shopifychangepricebutton" >Change</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>

    $(document).ready (function (){


        $('#shopifychangepricebutton').on('click', function() {


          location.href = "{{ url('/shopifypricechange') }}?22="+$("#shopifychangepricevalue22").val()+"&21="+$("#shopifychangepricevalue21").val()+"&18="+$("#shopifychangepricevalue18").val();


         });
    });

  </script>
