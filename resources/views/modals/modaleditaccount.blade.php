{{-- Port of modals/modaleditaccount.php (POST handler: Modals\ModaleditaccountController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaleditaccount') }}">
@csrf
<x-edit-guard doc="account" modal />
<div class="modal fade" id="editaccountmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-university fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Account</b></h3>

        <div class="row" id="codeeditaccountwrap">

        {{-- FTA plan R1.4: QuickBooks account number (optional, unique; App\Support\AccountCodes) --}}
        <div class="col-md-6">
            <label>Account No. <small class="text-muted">(optional)</small></label>
                      <div class="input-group">
                        <input type="text" class="form-control" name="codeeditaccount" id="codeeditaccount" maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9.\-]*" title="Up to 20 letters, digits, dots or dashes" autocomplete="off" placeholder="e.g. 1010">
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-hashtag" style="color:black"></i></span>
                        </div>
                </div>
        </div>
        </div>

        <div class="row">

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameeditaccount" id="nameeditaccount"  style="text-transform: capitalize;" autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6">

            <label>Account Type &rsaquo; Detail Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">

                      <select  class="form-control typeeditaccount" name="typeeditaccount" id="typeeditaccount"  autocomplete="off" tabindex="-1" style="pointer-events:none;"     readonly     >
                          <option value=""  disabled selected>Select Type</option>
                          <option value="1">Bank</option>
                          <option value="12">Cash</option>
                          <option value="2">Expense</option>
                          <option value="4">Other Income</option>
                          <option value="5">Liability</option>
                          <option value="6">Current Asset</option>
                          <option value="7">Fixed/Deposits Asset</option>
                          <option value="8">Long Term Liability</option>
                          <option value="9">Loan</option>
                          <option value="10">Opening Balance Equities</option>
                          {{-- shown for the Shareholders account only; never a choice --}}
                          <option value="11" disabled>Shareholders' Equity</option>


                          <option value="" disabled>----------</option>


                          @foreach (\Illuminate\Support\Facades\DB::table('tbl_subaccount')->get() as $rowsubcategory)
                            <option value="{{ $rowsubcategory->type }}-{{ $rowsubcategory->id }}" >{{ accounttypename($rowsubcategory->type) }} &gt; {{ $rowsubcategory->name }}</option>
                          @endforeach

                      </select>

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-text-height" style="color:black"></i></span>
                        </div>
                </div>
                <small class="text-muted d-block" id="typeeditaccounthint">The account type stays; the detail type can change within it.</small>
                @include('partials.account-detail-type-inline', ['select' => 'typeeditaccount', 'mode' => 'edit'])

      </div>
          </div>


          <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptioneditaccount" id="descriptioneditaccount"  autocomplete="off" style="height:100px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
          </div>
          <br>


          <div class="row">

                <div class="col-md-6">

                <label>Currency</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                <div class="input-group">
                        <select  class="form-control" name="currencyeditaccount" id="currencyeditaccount"  tabindex="-1" style="pointer-events:none;"      readonly>
                        <option value="" disabled selected>Select Currency</option>
                            {!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}
                        </select>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                        </div>
                </div>

                </div>

                <div class="col-md-6">

                  <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                              <div class="input-group">
                                <select  class="form-control brancheditaccount"  name="brancheditaccount" id="brancheditaccount"  autocomplete="off" tabindex="-1" style="pointer-events:none;"     readonly>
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

          {{-- QuickBooks "Is sub-account": the options come with the account (ajaxedit type 13 "parentoptions") --}}
          <div id="subeditaccountwrap">
          <br>
          <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="issubeditaccount" name="issubeditaccount" value="1">
            <label class="custom-control-label" for="issubeditaccount"><b>Is sub-account</b></label>
          </div>
          <div id="parenteditaccountwrap" style="display:none">
            <label>Parent account</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
              <select class="form-control" name="parenteditaccount" id="parenteditaccount" autocomplete="off">
                <option value="">Select the parent account</option>
              </select>
              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-sitemap" style="color:black"></i></span>
              </div>
            </div>
            <small class="text-muted">Accounts of the same type and branch, other than this account's own sub-accounts.</small>
          </div>
          </div>

    <input name="editaccountid" id="editaccountid" value="" style="display:none">


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditaccount" name="saveeditaccount" value="saveeditaccount">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

@push('scripts')
<script>
// QuickBooks: editing, the account type stays and the detail type can change within it. Called by
// the page filling the modal (viewaccounts) with the account's type, and after a detail type is added.
// A Shareholders account, or a type the list does not offer, keeps the select fixed.
window.ejLimitEditAccountType = function (type) {
  var select = $('#typeeditaccount');
  if (type !== undefined) { select.data('accountType', String(type)); }
  type = String(select.data('accountType') || '');

  var fixed = type === '' || type === '11' || select.val() === null;
  select.find('option').each(function () {
    var value = String($(this).attr('value') || '');
    if (value === '' || value === '11') { return; } // placeholder, separator, Shareholders: never a choice
    var mine = fixed ? true : (value === type || value.indexOf(type + '-') === 0);
    $(this).prop('disabled', !mine).prop('hidden', !mine);
  });
  select.css('pointer-events', fixed ? 'none' : '').attr('tabindex', fixed ? '-1' : null).prop('readonly', fixed);
  $('#typeeditaccounthint').toggle(!fixed);
  $('#editaccountmodal .ej-detailtype-inline').toggle(!fixed);
  $('#editaccountmodal .ej-detailtype-panel').hide();
};

$(document).ready(function () {
  $('#issubeditaccount').on('change', function () {
    var on = $(this).is(':checked');
    $('#parenteditaccountwrap').toggle(on);
    $('#parenteditaccount').prop('required', on);
  });
});
</script>
@endpush

