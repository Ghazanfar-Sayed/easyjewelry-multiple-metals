{{--
  The Metal filter of a Classic document list (App\Support\MetalListing): "All metals" or one of the
  metals the branch trades, as ?metal=<metal type id>; keeps the rest of the query string. Nothing
  when the branch trades one metal only ($metals is then empty).

  @include('pages.partials.metal-list-filter', ['metals' => $metals, 'metal' => $metal])
--}}
@if (count($metals) > 1)
  <form method="get" action="{{ url()->current() }}" class="form-inline mb-3" id="listmetalfilter">
    @foreach (request()->except('metal') as $name => $value)
      @if (is_scalar($value))
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
      @endif
    @endforeach
    <label for="listmetal" class="mr-2"><b>Metal</b></label>
    <select name="metal" id="listmetal" class="form-control" onchange="this.form.submit()">
      <option value="">All metals</option>
      @foreach ($metals as $metalid => $label)
        <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
      @endforeach
    </select>
  </form>
@endif
