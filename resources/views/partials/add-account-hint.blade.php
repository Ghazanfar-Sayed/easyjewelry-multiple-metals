{{-- PORT-ERA ADDITION: the hint under an account select that has the "Add Account" button (partials/add-account-button). Keep it single-line and free of single quotes: the pages' new-row JS template strings render it too. --}}
@if (\App\Support\LegacyAccess::can('account.create'))
<small class="form-text text-muted">Not in the list? Click "Add Account" to add a new account right here.</small>
@endif
