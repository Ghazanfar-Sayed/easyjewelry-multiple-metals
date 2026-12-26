{{--
  PORT-ERA ADDITION: "Add Account" next to an account select on a document form (the cheque's Paid from
  and its lines' Account / party), the same global Add Account modal (modals/modaladdaccount) as on the
  accounts pages. Only for roles with account.create. data-account-type preselects the modal's
  Account Type (1 = Bank, 2 = Expense) so the new account shows in that select's list. Saving the
  modal reloads the page with the new account in the list.

  Rendered into the pages' new-row JS template strings too: keep it single-line and free of
  single quotes.

  @param int $accountType  1 = bank-like accounts (the cheque's Paid from), 2 = expense / income (a line's Account)
--}}
@if (\App\Support\LegacyAccess::can('account.create'))
<button type="button" class="btn btn-warning btn-flat btn-xs float-right" data-toggle="modal" data-target="#addaccountmodal" data-backdrop="static" data-keyboard="false" data-account-type="{{ $accountType ?? '' }}">Add Account</button>
@endif
