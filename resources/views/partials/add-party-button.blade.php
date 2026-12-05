{{--
  PORT-ERA ADDITION: "Add Party" next to a party select on a document form (fixing, currency and metal
  transactions), the same global Add Party modal (modals/modaladdparty) as on the invoice / bill pages.
  Only for roles with party.create. Saving the modal reloads the page with the new party in the list.
--}}
@if (\App\Support\LegacyAccess::can('party.create'))
<button type="button" class="btn btn-warning btn-flat btn-xs float-right" data-toggle="modal" data-target="#addpartymodal" data-backdrop="static" data-keyboard="false">Add Party</button>
@endif
