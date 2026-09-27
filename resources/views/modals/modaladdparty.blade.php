{{-- Port of modals/modaladdparty.php (POST handler: Modals\ModaladdpartyController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<style>
  .iti { width: 88%; }
</style>
<form type="action" method="post" id="addpartyform" action="{{ url('/modals/modaladdparty') }}">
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
                      <option value=""   disabled>Select Type</option>
                      <option value="1" selected>Retail</option>
                      <option value="2" >Business</option>
                      <option value="5" >Online</option>
                      <option value="3">Partners & Equities</option>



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

                  <label>Contact Number</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <div class="input-group">
                    <input type="text" class="form-control" id="numberformatteraddparty"    autocomplete="off"  required>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-phone" style="color:black"></i></span>
                    </div>
                    <input class="contact_numberaddparty"  id="contact_numberaddparty" name="contact_numberaddparty" style="display:none;"/>
                  </div>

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
                      <input  class="form-control trnaddparty" name="trnaddparty" id="trnaddparty"  autocomplete="off" >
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



                    <div class="col-md-6">

                <label>Place of Birth</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input  class="form-control" name="placeofbirthaddparty" id="placeofbirthaddparty"  autocomplete="off" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                          </div>
                  </div>


              </div>

                  <div class="col-md-6">

                <label>Birthday</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input  type="date" class="form-control" name="birthdayaddparty" id="birthdayaddparty"  autocomplete="off" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                          </div>
                  </div>


              </div>

                 <div class="col-md-6">

                <label>Passport/ ID #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input  class="form-control" name="pidaddparty" id="pidaddparty"  autocomplete="off" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                          </div>
                  </div>


              </div>


                    <div class="col-md-6">

                <label>Nationality</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input  class="form-control" name="nationalityaddparty" id="nationalityaddparty"  autocomplete="off" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                          </div>
                  </div>


              </div>

                <div class="col-md-6">

                <label>Resedential Status</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              <select  class="form-control resedentialstatusaddparty"  name="resedentialstatusaddparty" id="resedentialstatusaddparty"  autocomplete="off"   >
                                <option value="" selected>Select Status</option>
                                <option >UAE Resident</option>
                                <option >UAE Citizen</option>
                                <option >Tourist</option>

                                  </select>
                              <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                              </div>
                      </div>



              </div>

                 <div class="col-md-6">

                <label>Address</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input  class="form-control" name="addressaddparty" id="addressaddparty"  autocomplete="off" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                          </div>
                  </div>


              </div>

               <div class="col-md-6">

                <label>Source of Fund/Wealth</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              <select  class="form-control sourceoffundaddparty"  name="sourceoffundaddparty" id="sourceoffundaddparty"  autocomplete="off"   >
                                <option value="" selected>Select Source</option>
                                <option >Savings</option>
                                <option >Gift</option>
                                <option >Business</option>
                                <option >Salary</option>

                                  </select>
                              <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                              </div>
                      </div>



              </div>

              <div class="col-md-6">

                <label>Political Connection</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              <select  class="form-control politicalconnectionaddparty"  name="politicalconnectionaddparty" id="politicalconnectionaddparty"  autocomplete="off"   >
                                <option value="" selected>Select Yes/No</option>
                                <option >Yes</option>
                                <option >No</option>

                                  </select>
                              <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                              </div>
                      </div>



              </div>

               <div class="col-md-6">

                <label>Employment Status</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              <select  class="form-control employmentstatushaddparty"  name="employmentstatushaddparty" id="employmentstatushaddparty"  autocomplete="off"   >
                                <option value="" selected>Select Status</option>
                                <option >Employed</option>
                                <option >Self-employed</option>
                                <option >Unemployed</option>

                                  </select>
                              <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                              </div>
                      </div>



              </div>

                <div class="col-md-6">

                <label>Employment Details</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                        <div class="input-group">
                          <input  class="form-control" name="employmentdetailsaddparty" id="employmentdetailsaddparty"  autocomplete="off" >
                          <div class="input-group-append">
                            <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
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

              $('#trnaddparty').mask('999999999999999');

              $('#currencyaddparty').val(1);



              $(".typeaddparty").on("change", function () {

                  if ($(this).val() == 1){
                    $('.trnaddparty').val("");
                    $('.trnaddparty').attr("readonly","readonly");
                  }else{
                    $('.trnaddparty').attr("readonly",false);
                    //$('.trnaddparty').attr("required","required");
                  }

               });


               var numberformatteraddparty = document.querySelector("#numberformatteraddparty");
               var itiaddparty = window.intlTelInput(numberformatteraddparty, {
                  utilsScript:"https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.13/js/utils.js",
                  autoPlaceholder : "aggressive",
                  initialCountry :"ae",
                  separateDialCode: true,
                });

                $("#addpartyform").on("submit", function () {
                    $('#contact_numberaddparty').val(itiaddparty.getNumber());
                });








          });
  </script>
