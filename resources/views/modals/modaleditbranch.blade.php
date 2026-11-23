{{-- Port of modals/modaleditbranch.php (POST handler: Modals\ModaleditbranchController) --}}
<form type="action" method="post" action="{{ url('/modals/modaleditbranch') }}">
@csrf
<x-edit-guard doc="branch" modal />
<div class="modal fade" id="editbranchmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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
      <h3 style="text-align:center"><b>Edit Branch</b></h3>

    <div class="row">

    <div class="col-md-6">

          <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="nameeditbranch" id="nameeditbranch"  style="text-transform: capitalize;"  autocomplete="off" required>
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                      </div>
                      </div>

    </div>


    <div class="col-md-6">

                <label>Email</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="emaileditbranch" id="emaileditbranch"   autocomplete="off" >
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                      </div>
                      </div>


          </div>

          <div class="col-md-6">

                <label>Landline Number</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="landlinenumbereditbranch" id="landlinenumbereditbranch"   autocomplete="off" >
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-phone" style="color:black"></i></span>
                      </div>
              </div>


          </div>

           <div class="col-md-6">

                <label>Mobile Number</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="mobilenumbereditbranch" id="mobilenumbereditbranch"   autocomplete="off" >
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-mobile" style="color:black"></i></span>
                      </div>
              </div>


          </div>





            <div class="col-md-12">

                <label>Address</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <div class="input-group">
                  <textarea  class="form-control" name="addresseditbranch" id="addresseditbranch"  autocomplete="off" style="height:50px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-map-marked-alt" style="color:black"></i></span>
                  </div>
                    </div>


              </div>

            {{-- Metal types the branch trades (new, App\Support\Metal): one or more; its documents only offer their items --}}
            <div class="col-md-6">

                <label>Metal Types</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <select class="form-control" name="metaltypeseditbranch[]" id="metaltypeseditbranch" multiple required>
                    @foreach (\App\Support\Metal::options() as $metalId => $metalName)
                    <option value="{{ $metalId }}">{{ $metalName }}</option>
                    @endforeach
                </select>
                <small style="color:#6c757d">The branch's invoices, bills and returns only offer the items of these metals.</small>

          </div>

            {{-- PORT-ERA ADDITION (FTA plan F2): the branch's place of supply, VAT return Boxes 1a-1g (App\Support\Emirates) --}}
            <div class="col-md-6">

                <label>Emirate</label>
                    <div class="input-group">
                      <select class="form-control" name="emirateeditbranch" id="emirateeditbranch">
                        <option value="">— company emirate —</option>
                        @foreach (\App\Support\Emirates::LIST as $code => $label)
                          <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                      </select>
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-map-marker-alt" style="color:black"></i></span>
                      </div>
                      </div>
                <small style="color:#6c757d">Where the branch's supplies take place. Blank = the company emirate (Settings &gt; General).</small>

          </div>

            {{-- Closing date (new, App\Support\ClosingDate) --}}
            <div class="col-md-6">

                <label>Closing Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="closingdateeditbranch" id="closingdateeditbranch" placeholder="dd/mm" autocomplete="off" >
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-lock" style="color:black"></i></span>
                      </div>
                      </div>
                <small style="color:#6c757d">Optional, day and month only (e.g. 31/12) — every year, once it has passed, the branch's transactions dated on or before it need the closing-date password (or up to the Settings &gt; General closing date, if that closes more).</small>

          </div>

          @if (\App\Support\ClosingDate::instance()->passwordSet())
            <div class="col-md-6">

                <label>Closing-Date Password</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="password" class="form-control" name="closingpasswordeditbranch" id="closingpasswordeditbranch" autocomplete="off" >
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-key" style="color:black"></i></span>
                      </div>
                      </div>
                <small style="color:#6c757d">Only needed to close less (an earlier closing date) or clear it.</small>

          </div>
          @endif



    </div>




      <input name="editbranchid" id="editbranchid" value="" style="display:none">


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditbranch" name="saveeditbranch" value="saveeditbranch" >Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>
$(document).ready (function (){

     // closing date (new): day and month only
     $('#closingdateeditbranch').mask('99/99');

     // metal types (new): one or more
     $('#metaltypeseditbranch').selectize({ maxItems: null });

});
</script>




