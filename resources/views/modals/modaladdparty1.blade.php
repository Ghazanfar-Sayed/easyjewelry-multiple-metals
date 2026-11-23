{{-- Port of modals/modaladdparty1.php (POST handler: Modals\Modaladdparty1Controller) --}}
{{-- Not part of includes/header.php: a page that wants this variant includes it explicitly. --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" id="addpartyform" action="{{ url('/modals/modaladdparty1') }}">
@csrf
<div class="modal fade" id="addpartymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-people-arrows fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add Party</b></h3>


    <div class="row">

      <div class="col-md-6">

        <label>Party Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="partynameaddparty" id="partynameaddparty"  autocomplete="off" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                  </div>
          </div>


      </div>

      <div class="col-md-6">

        <label>Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control typeaddparty" name="typeaddparty" id="typeaddparty"  autocomplete="off" required>
                      <option value=""  selected disabled>Select Type</option>
                      @include('partials.party-type-options', ['selected' => null])
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                  </div>
          </div>

      </div>





</div>



      <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptionaddparty" id="descriptionaddparty"  autocomplete="off" style="height:100px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
          </div>
          <br>



          <div class="row">

                  <div class="col-md-6">

                  @include('modals.partials.party-phone-field', ['s' => 'addparty'])

              </div>

              <div class="col-md-6">

              <label>Email</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
              <input type="email" class="form-control emailaddparty" name="emailaddparty"  style="text-transform: lowercase;"  autocomplete="off" >

              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
              </div>
              </div>


            </div>

             <div class="col-md-4">

          <label>Currency</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

              <div class="input-group">
                      <select  class="form-control" name="currencyaddparty" id="currencyaddparty"   required>
                      <option value="" disabled selected>Select Currency</option>
                          {!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}
                      </select>
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                      </div>
              </div>

          </div>

          <div class="col-md-4">

              <label>TRN</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input  class="form-control trnaddparty" name="trnaddparty" id="trnaddparty"  autocomplete="off" inputmode="numeric" placeholder="15 digits" title="A UAE TRN is 15 digits">
                      <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-file-signature" style="color:black"></i></span>
                      </div>
              </div>

              </div>


              <div class="col-md-4">

                <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              <select  class="form-control branchaddparty"  name="branchaddparty" id="branchaddparty"  autocomplete="off"   required>
                                <option value="" disabled selected>Select Branch</option>
                                @if ($sessionbranchid == 0)
                                  {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
                                @else
                                  <option value="{{ $sessionbranchid }}" selected>{{ fetchbranchname($sessionbranchid) }}</option>
                                @endif
                                  </select>
                              <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-store-alt" style="color:black"></i></span>
                              </div>
                      </div>



              </div>


          </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddparty" name="saveaddparty" value="saveaddparty">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
          $(document).ready (function (){

              // not masked: a mask dropped a 16th digit silently; the server refuses a wrong TRN with its reason (PartyTax::fromInput())


              $(".typeaddparty").on("change", function () {

                  // "No TRN" party types (Retail): data-notrn on the option (partials/party-type-options)
                  if ($(this).find('option:selected').data('notrn') == 1){
                    $('.trnaddparty').val("");
                    $('.trnaddparty').attr("readonly","readonly");
                  }else{
                    $('.trnaddparty').attr("readonly",false);
                    $('.trnaddparty').attr("required","required");
                  }

               });










          });
  </script>
