{{-- Port of modals/modalshopifypricecheck.php (view only; navigates to /shopifypricecheck?22=&21=&18=) --}}


<form type="action" method="post">
@csrf
<div class="modal fade" id="shopifypricecheckmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-store fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>

      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Shopify Price Check</b></h3>
        <br><br>

        <div class="row">
        <div class="col-md-4">

        <label>22K</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                    <div class="input-group" style="flex:1">
                    <input type="text"   class="form-control shopifycheckpricevalue22" id="shopifycheckpricevalue22"  autocomplete="off" placeholder="Rate (g/AED)"    required>
                    <div class="input-group-append">
                    <span class="input-group-text"><b>g/AED</b></span>
                    </div>

          </div>

</div>

<div class="col-md-4">

<label>21K</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

            <div class="input-group" style="flex:1">
            <input type="text"   class="form-control shopifycheckpricevalue21" id="shopifycheckpricevalue21"  autocomplete="off" placeholder="Rate (g/AED)"    required>
            <div class="input-group-append">
            <span class="input-group-text"><b>g/AED</b></span>
            </div>

  </div>

</div>

<div class="col-md-4">

<label>18K</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

            <div class="input-group" style="flex:1">
            <input type="text"   class="form-control shopifycheckpricevalue18" id="shopifycheckpricevalue18"  autocomplete="off" placeholder="Rate (g/AED)"    required>
            <div class="input-group-append">
            <span class="input-group-text"><b>g/AED</b></span>
            </div>

  </div>

</div>
</div>


      </div>
      <div class="modal-footer">

      <button  type="button" class="btn btn-success btn-flat" id="shopifycheckpricebutton" >Check</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>

    $(document).ready (function (){


        $('#shopifycheckpricebutton').on('click', function() {

            location.href = "{{ url('/shopifypricecheck') }}?22="+$("#shopifycheckpricevalue22").val()+"&21="+$("#shopifycheckpricevalue21").val()+"&18="+$("#shopifycheckpricevalue18").val();

         });
    });

  </script>
