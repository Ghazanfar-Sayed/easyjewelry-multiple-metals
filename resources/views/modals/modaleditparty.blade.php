{{-- Port of modals/modaleditparty.php (POST handler: Modals\ModaleditpartyController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" id="editpartyform" action="{{ url('/modals/modaleditparty') }}">
@csrf
<x-edit-guard doc="party" modal />
<div class="modal fade" id="editpartymodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-people-arrows fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Party</b></h3>


      <div class="row">

            <div class="col-md-6">

              <label>Party Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input  class="form-control" name="partynameeditparty" id="partynameeditparty"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                        </div>
                </div>


            </div>

            <div class="col-md-6">

              <label>Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <select  class="form-control typeeditparty" name="typeeditparty" id="typeeditparty"  autocomplete="off" required>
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
                  <textarea  class="form-control" name="descriptioneditparty" id="descriptioneditparty"  autocomplete="off" style="height:100px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
          </div>


          <div class="row">

          <div class="col-md-6">

                  <label>Contact Number</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <div class="input-group">
                    <input type="text" class="form-control" id="numberformattereditparty"  autocomplete="off" required>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-phone" style="color:black"></i></span>
                    </div>
                    <input class="contact_numbereditparty"  id="contact_numbereditparty" name="contact_numbereditparty" style="display:none;"/>

                  </div>

              </div>

              <div class="col-md-6">

              <label>Email</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
              <input type="email" class="form-control emaileditparty" name="emaileditparty" id="emailneditparty" style="text-transform: lowercase;"  autocomplete="off" >

              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
              </div>
              </div>


            </div>

          <div class="col-md-4">

                <label>Currency</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                    <select  class="form-control" name="currencyeditparty" id="currencyeditparty"  tabindex="-1" style="pointer-events:none;"  readonly>
                    <option value="" disabled>Select Currency</option>
                        {!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}
                    </select>
                    <div class="input-group-append">
                      <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                    </div>
                </div>

          </div>

        <div class="col-md-4">

          <label>Trn</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control trneditparty" name="trneditparty" id="trneditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-pallet" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-4">

        <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                              {{-- read-only in the legacy modal; now changeable while the party has no records in its branch
                                   (viewparties sets it read-only from ajaxedit "branchlocked", App\Models\Party::branchLocked()) --}}
                              <select  class="form-control brancheditparty"  name="brancheditparty" id="brancheditparty"  autocomplete="off">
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
                      <small class="form-text text-muted" id="brancheditpartylocked"></small>

        </div>

        @include('modals.partials.party-tax-fields', ['s' => 'editparty'])

        <div class="col-md-12"><hr style="margin:6px 0"><b>KYC</b></div>

        {{-- The KYC block of the add modal (legacy modaleditparty.php had none, so these columns
             could never be corrected once the party was saved; they print on the invoice). --}}

        <div class="col-md-6">

          <label>Place of Birth</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="placeofbirtheditparty" id="placeofbirtheditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-6">

          <label>Birthday</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  type="date" class="form-control" name="birthdayeditparty" id="birthdayeditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-6">

          <label>Passport/ ID #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="pideditparty" id="pideditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-6">

          <label>Nationality</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control" name="nationalityeditparty" id="nationalityeditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-6">

          <label>Resedential Status</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  {{-- legacy <option> without a value: the label is the stored value --}}
                  <select  class="form-control resedentialstatuseditparty"  name="resedentialstatuseditparty" id="resedentialstatuseditparty"  autocomplete="off" >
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
                  <input  class="form-control" name="addresseditparty" id="addresseditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                  </div>
          </div>

        </div>

        <div class="col-md-6">

          <label>Source of Fund/Wealth</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control sourceoffundeditparty"  name="sourceoffundeditparty" id="sourceoffundeditparty"  autocomplete="off" >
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
                  <select  class="form-control politicalconnectioneditparty"  name="politicalconnectioneditparty" id="politicalconnectioneditparty"  autocomplete="off" >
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
                  <select  class="form-control employmentstatuseditparty"  name="employmentstatuseditparty" id="employmentstatuseditparty"  autocomplete="off" >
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
                  <input  class="form-control" name="employmentdetailseditparty" id="employmentdetailseditparty"  autocomplete="off" >
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question" style="color:black"></i></span>
                  </div>
          </div>

        </div>


      </div>

          <input name="editpartyid" id="editpartyid" value="" style="display:none">




      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditparty" name="saveeditparty" value="saveeditparty">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>
          $(document).ready (function (){

              $('#trneditparty').mask('999999999999999');

              $(".typeeditparty").on("change", function () {

                    // "No TRN" party types (Retail): data-notrn on the option (partials/party-type-options)
                    if ($(this).find('option:selected').data('notrn') == 1){
                      $('.trneditparty').val("");
                      $('.trneditparty').attr("readonly","readonly");
                    }else{
                      $('.trneditparty').attr("readonly",false);
                      //$('.trneditparty').attr("required","required");
                    }

              });



               var numberformattereditparty = document.querySelector("#numberformattereditparty");
               var itieditparty = window.intlTelInput(numberformattereditparty, {
                  utilsScript:"https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.13/js/utils.js",
                  autoPlaceholder : "aggressive",
                  initialCountry :"ae",
                  separateDialCode: true,
                });

                $("#editpartyform").on("submit", function () {
                    $('#contact_numbereditparty').val(itieditparty.getNumber());
                 });




          });
  </script>
