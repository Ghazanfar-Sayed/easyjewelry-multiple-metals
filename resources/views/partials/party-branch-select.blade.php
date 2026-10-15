{{--
  Party branch multi-select of modaladdparty / modaleditparty (App\Models\Party): "All Branches" (0)
  or one or more branches. Only users who see every branch choose; for the others the select is
  disabled (not posted) and the controller keeps / sets their own branch.
  $name / $id: field name (posted as $name[]) and id; $selected: preselected branch ids.
  The edit modal sets data('locked') to the branches the party has records in: they stay selected.
--}}
@php($partybranchchoose = \App\Models\Party::canChooseBranches())
<select class="form-control partybranchselect" name="{{ $name }}[]" id="{{ $id }}" multiple="multiple" data-width="100%"
  autocomplete="off" @if ($partybranchchoose) required @else disabled @endif>
  <option value="{{ \App\Models\Party::ALL_BRANCHES }}" @selected(in_array(\App\Models\Party::ALL_BRANCHES, $selected ?? [], true))>All Branches</option>
  @foreach (\Illuminate\Support\Facades\DB::table('tbl_branch')->get() as $partybranch)
    <option value="{{ $partybranch->id }}" @selected(in_array((int) $partybranch->id, $selected ?? [], true))>{{ $partybranch->name }}</option>
  @endforeach
</select>

@once
<script>
  // "All Branches" replaces the single branches and the other way round; a branch in
  // data('locked') (the party has records there) cannot be taken off.
  function partybranchselect(select) {
    var $select = $(select), busy = false, all = '{{ \App\Models\Party::ALL_BRANCHES }}';
    var locked = function () { return ($select.data('locked') || []).map(String); };

    $select.selectize({
      plugins: ['remove_button'],
      placeholder: 'Select Branch',
      onItemAdd: function (value) {
        if (busy) return;
        busy = true;
        var self = this;
        if (value === all) {
          self.items.slice().forEach(function (item) { if (item !== all) self.removeItem(item, true); });
          self.close();
        } else if (self.items.indexOf(all) !== -1) {
          self.removeItem(all, true);
          locked().forEach(function (item) { self.addItem(item, true); });
        }
        busy = false;
      },
      onItemRemove: function (value) {
        if (busy) return;
        busy = true;
        var self = this;
        if (value === all) {
          locked().forEach(function (item) { self.addItem(item, true); });
        } else if (self.items.indexOf(all) === -1 && locked().indexOf(value) !== -1) {
          self.addItem(value, true);
          swal('Branch in use', 'The party has records in ' + self.options[value].text + ', so it must stay in that branch.', 'warning');
        }
        busy = false;
      }
    });
  }
</script>
@endonce
