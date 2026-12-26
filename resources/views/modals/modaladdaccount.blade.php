{{-- Port of modals/modaladdaccount.php (POST handler: Modals\ModaladdaccountController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaladdaccount') }}">
@csrf
<div class="modal fade" id="addaccountmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Add Account</b></h3>

        <div class="row">

        {{-- FTA plan R1.4: QuickBooks account number (optional, unique; App\Support\AccountCodes) --}}
        <div class="col-md-6">
            <label>Account No. <small class="text-muted">(optional)</small></label>
                      <div class="input-group">
                        <input type="text" class="form-control" name="codeaddaccount" id="codeaddaccount" maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9.\-]*" title="Up to 20 letters, digits, dots or dashes" autocomplete="off" placeholder="e.g. 1010">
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
                        <input type="text" class="form-control" name="nameaddaccount" id="nameaddaccount"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6">

            <label>Account Type &rsaquo; Detail Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                      <div class="input-group">

                      <select  class="form-control typeaddaccount" name="typeaddaccount" id="typeaddaccount"  autocomplete="off" required>
                          <option value=""  selected disabled>Select Type</option>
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

                          <option value="" disabled>----------</option>
                          @foreach (\Illuminate\Support\Facades\DB::table('tbl_subaccount')->get() as $rowsubcategory)
                            <option value="{{ $rowsubcategory->type }}-{{ $rowsubcategory->id }}" >{{ accounttypename($rowsubcategory->type) }} &gt; {{ $rowsubcategory->name }}</option>
                          @endforeach

                      </select>

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-text-height" style="color:black"></i></span>
                        </div>
                </div>
                @include('partials.account-detail-type-inline', ['select' => 'typeaddaccount', 'mode' => 'add'])

      </div>
          </div>


          <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptionaddaccount" id="descriptionaddaccount"  autocomplete="off" style="height:100px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
          </div>
          <br>


          <div class="row">

                <div class="col-md-6">

                <label>Currency</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                <div class="input-group">
                        <select  class="form-control" name="currencyaddaccount" id="currencyaddaccount"   required>
                        {{-- AED preselected (AccountResource::defaultCurrencyId, same as /admin) --}}
                        @php($defaultCurrency = \App\Filament\Resources\Accounts\AccountResource::defaultCurrencyId())
                        <option value="" disabled @selected($defaultCurrency === null)>Select Currency</option>
                            @foreach (\App\Filament\Resources\Accounts\AccountResource::currencyOptions() as $currencyId => $currencyName)
                                <option value="{{ $currencyId }}" @selected((int) $currencyId === $defaultCurrency)>{{ $currencyName }}</option>
                            @endforeach
                        </select>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                        </div>
                </div>

                </div>

                <div class="col-md-6">

                  <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                              <div class="input-group">
                                <select  class="form-control branchaddaccount"  name="branchaddaccount" id="branchaddaccount"  autocomplete="off"   required>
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


          {{-- QuickBooks "Is sub-account": a parent of the same type and branch (App\Models\Account::parentCandidates()) --}}
          <br>
          <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="issubaddaccount" name="issubaddaccount" value="1">
            <label class="custom-control-label" for="issubaddaccount"><b>Is sub-account</b></label>
          </div>
          <div id="parentaddaccountwrap" style="display:none">
            <label>Parent account</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
              <select class="form-control" name="parentaddaccount" id="parentaddaccount" autocomplete="off">
                <option value="">Select the parent account</option>
                @foreach (\App\Models\Account::parentCandidates($sessionbranchid) as $parentcandidate)
                  <option value="{{ $parentcandidate['id'] }}" data-type="{{ $parentcandidate['type'] }}" data-branch="{{ $parentcandidate['branch'] }}">{{ $parentcandidate['name'] }}</option>
                @endforeach
              </select>
              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-sitemap" style="color:black"></i></span>
              </div>
            </div>
            <small class="text-muted" id="parentaddaccounthint">Accounts of the chosen type and branch. The parent total includes this account.</small>
          </div>

      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddaccount" name="saveaddaccount" value="saveaddaccount">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

@push('scripts')
<script>
$(document).ready(function () {
  // QuickBooks: the parent list holds the accounts of the chosen type and branch only
  function filterparentaddaccount() {
    var type = ($('#typeaddaccount').val() || '').split('-')[0];
    var branch = $('#branchaddaccount').val() || '';
    var on = $('#issubaddaccount').is(':checked');

    $('#parentaddaccountwrap').toggle(on);
    $('#parentaddaccount').prop('required', on);
    $('#parentaddaccount option[data-type]').each(function () {
      var fits = type !== '' && String($(this).data('type')) === type && (branch === '' || String($(this).data('branch')) === branch);
      $(this).prop('hidden', !fits).prop('disabled', !fits);
    });
    if ($('#parentaddaccount option:selected').prop('disabled')) {
      $('#parentaddaccount').val('');
    }
    $('#parentaddaccounthint').text(type === '' ? 'Choose the account type first.' : 'Accounts of the chosen type and branch. The parent total includes this account.');
  }

  $('#typeaddaccount, #branchaddaccount, #issubaddaccount').on('change', filterparentaddaccount);

  // PORT-ERA ADDITION: an "Add Account" button on a document page (partials/add-account-button)
  // carries the account type its select lists (data-account-type: 1 = the cheque's Bank, 2 = a
  // cheque line's Account): preselect it so the new account shows in that select's list
  $('#addaccountmodal').on('show.bs.modal', function (e) {
    var accountType = $(e.relatedTarget).data('account-type');
    if (accountType) {
      $('#typeaddaccount').val(String(accountType)).trigger('change');
    }
  });

  $('#addaccountmodal').on('show.bs.modal', filterparentaddaccount);
});
</script>
@endpush
