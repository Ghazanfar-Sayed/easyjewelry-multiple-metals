{{-- Port of modals/modaladdsubaccount.php (POST handler: Modals\ModaladdsubaccountController) --}}
<form type="action" method="post" action="{{ url('/modals/modaladdsubaccount') }}">
@csrf
<div class="modal fade" id="addsubaccountmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Add Detail Type</b></h3>

        <div class="row">

        <div class="col-md-4">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameaddsubaccount" id="nameaddsubaccount"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-4">

            <label>Account</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">

                      <select  class="form-control typeaddsubaccount" name="typeaddsubaccount" id="typeaddsubaccount"  autocomplete="off" required>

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
                     </select>

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-text-height" style="color:black"></i></span>
                        </div>
                </div>

      </div>
      </div>










      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddsubaccount" name="saveaddsubaccount" value="saveaddsubaccount">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

@push('scripts')
<script>
$(document).ready(function () {
  // Opened from Add Account (its only button): a type chosen there is this sub account's type, and read-only.
  $('#addsubaccountmodal').on('show.bs.modal', function () {
    var type = ($('#typeaddaccount').val() || '').split('-')[0];

    $('#typeaddsubaccount').val(type)
      .css('pointer-events', type ? 'none' : '')
      .attr('tabindex', type ? '-1' : null)
      .prop('readonly', type !== '');
  });
});
</script>
@endpush
