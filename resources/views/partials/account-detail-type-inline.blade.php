{{--
  QuickBooks "+ Add new" in the Detail Type list: add a detail type without leaving the Add / Edit
  Account modal (POST /ajax/ajaxadddetailtype -> App\Models\SubAccount::addInline(), permission
  account.create like modals/modaladdsubaccount). The new "Type > Name" option is added to the
  account select and chosen. Editing, the type is the account's own (it never changes).
  Inputs carry no name: nothing of this goes with the account form.

  @param string $select  id of the account's "Account Type › Detail Type" select
  @param string $mode    'add' | 'edit'
--}}
@if (\App\Support\LegacyAccess::can('account.create'))
<div class="ej-detailtype-inline" data-select="#{{ $select }}" data-mode="{{ $mode }}">
  <small class="text-muted">Not in the list? Use "Add detail type" to add one right here.</small>
  <button type="button" class="btn btn-link btn-sm p-0 ml-1 align-baseline ej-detailtype-open"><i class="fas fa-plus"></i> Add detail type</button>

  <div class="card card-body bg-light p-2 mt-2 mb-0 ej-detailtype-panel" style="display:none">
    <div class="form-row">
      <div class="col-sm-6 mb-2">
        <label class="mb-1 small">Detail type name</label>
        <input type="text" class="form-control form-control-sm ej-detailtype-name" maxlength="200" autocomplete="off">
      </div>
      <div class="col-sm-6 mb-2">
        <label class="mb-1 small">Account type</label>
        <select class="form-control form-control-sm ej-detailtype-type">
          <option value="" disabled selected>Select Type</option>
          @foreach (\App\Filament\Resources\SubAccounts\SubAccountResource::typeOptions() as $code => $label)
            <option value="{{ $code }}">{{ $label }}</option>
          @endforeach
        </select>
      </div>
    </div>
    <div class="text-danger small mb-2 ej-detailtype-error" style="display:none"></div>
    <div>
      <button type="button" class="btn btn-success btn-sm ej-detailtype-save">Save detail type</button>
      <button type="button" class="btn btn-default btn-sm ej-detailtype-cancel">Cancel</button>
    </div>
  </div>
</div>

@once
@push('scripts')
<script>
$(document).ready(function () {
  function ejDetailTypeOf(select) {
    return String($(select).data('accountType') || String($(select).val() || '').split('-')[0] || '');
  }

  function ejDetailTypeSave(box) {
    var select = $(box.data('select'));
    var name = $.trim(box.find('.ej-detailtype-name').val());
    var type = box.find('.ej-detailtype-type').val();
    var error = box.find('.ej-detailtype-error').hide();

    if (!name) { error.text('Enter the name of the detail type').show(); return; }
    if (!type) { error.text('Choose the account type of the detail type').show(); return; }

    var button = box.find('.ej-detailtype-save').prop('disabled', true);
    $.post('{{ url('/ajax/ajaxadddetailtype') }}', {name: name, type: type})
      .done(function (data) {
        // both account modals list every detail type
        $('#typeaddaccount, #typeeditaccount').each(function () {
          if (!$(this).find('option[value="' + data.value + '"]').length) {
            $(this).append($('<option>', {value: data.value, text: data.label}));
          }
        });
        if (window.ejLimitEditAccountType) { window.ejLimitEditAccountType(); }
        select.val(data.value).trigger('change');
        box.find('.ej-detailtype-name').val('');
        box.find('.ej-detailtype-panel').slideUp(150);
      })
      .fail(function (xhr) {
        var message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message
          : (xhr.status === 403 ? 'You may not add detail types.' : 'Please try again.');
        error.text(message).show();
      })
      .always(function () { button.prop('disabled', false); });
  }

  $(document).on('click', '.ej-detailtype-open', function () {
    var box = $(this).closest('.ej-detailtype-inline');
    var type = ejDetailTypeOf(box.data('select'));
    var locked = box.data('mode') === 'edit';

    box.find('.ej-detailtype-type').val(type).prop('disabled', locked);
    box.find('.ej-detailtype-error').hide();
    box.find('.ej-detailtype-panel').slideDown(150);
    box.find('.ej-detailtype-name').val('').trigger('focus');
  });

  $(document).on('click', '.ej-detailtype-cancel', function () {
    $(this).closest('.ej-detailtype-inline').find('.ej-detailtype-panel').slideUp(150);
  });

  $(document).on('click', '.ej-detailtype-save', function () {
    ejDetailTypeSave($(this).closest('.ej-detailtype-inline'));
  });

  // Enter in the name saves the detail type, not the account form around it
  $(document).on('keydown', '.ej-detailtype-name', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      ejDetailTypeSave($(this).closest('.ej-detailtype-inline'));
    }
  });
});
</script>
@endpush
@endonce
@endif
