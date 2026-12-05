{{-- PORT-ERA ADDITION: the hint under a party select that has the "Add Party" button (partials/add-party-button). --}}
@if (\App\Support\LegacyAccess::can('party.create'))
<small class="form-text text-muted">Not in the list? Click "Add Party" to add a new party right here.</small>
@endif
