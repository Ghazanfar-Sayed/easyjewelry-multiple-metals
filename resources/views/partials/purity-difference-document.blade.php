{{--
  View Bill / View Bill Wholesale / View Purchase Return: the lines whose purity is not the item's standard one
  (App\Support\PurityDifference); nothing on a document without one.
  $doc      bill / purchase_return
  $id       the document
  $currency tbl_currency id of the document
--}}
@php
  $purityReport = \App\Services\PurityDifferenceReport::class;
  $purityLines = app($purityReport)->document($doc, $id);
@endphp
@if ($purityLines !== [])
<div class="px-3 pb-3" id="puritydifference">
  <h5 class="mb-2">Purity Difference{{ $doc === 'purchase_return' ? ' taken back' : '' }}</h5>
  <div class="table-responsive">
    <table class="table table-bordered table-sm mb-1">
      <thead>
        <tr>
          <th>Item</th>
          @foreach ($purityReport::FIGURES as $figure => $label)
            <th class="text-right">{{ $label }}{{ $figure === 'amount' ? ' ('.fetchcurrencyabb($currency).')' : '' }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @foreach ($purityLines as $line)
          <tr>
            <td>{{ $line['item_code'] }}</td>
            @foreach (array_keys($purityReport::FIGURES) as $figure)
              <td class="text-right">{{ $purityReport::format($figure, $line[$figure]) }}</td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
      @if (count($purityLines) > 1)
      <tfoot>
        <tr class="font-weight-bold">
          <td>Total</td>
          @foreach (array_keys($purityReport::FIGURES) as $figure)
            <td class="text-right">{{ in_array($figure, $purityReport::SUMS, true) ? $purityReport::format($figure, array_sum(array_column($purityLines, $figure))) : '' }}</td>
          @endforeach
        </tr>
      </tfoot>
      @endif
    </table>
  </div>
  <small class="text-muted">{{ $purityReport::documentNote($doc) }}</small>
</div>
@endif
