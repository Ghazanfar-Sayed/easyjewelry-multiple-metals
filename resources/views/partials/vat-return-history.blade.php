{{-- FTA plan R1.7: the earlier filings of a VAT return that was reopened (VatReturnService::history()),
     shared by the panel's VAT Return page and the classic /vatreturn. Needs $history, $money. --}}
@if (! empty($history))
  <table class="table table-sm table-bordered w-full text-sm">
    <thead>
      <tr>
        <th class="text-left">Filed on</th>
        <th class="text-left">FTA reference</th>
        <th class="text-left">Filed by</th>
        <th class="text-right">Box 12 VAT due</th>
        <th class="text-right">Box 13 recoverable</th>
        <th class="text-right">Box 14 payable</th>
        <th class="text-left">Reopened</th>
        <th class="text-left">Reason</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($history as $filing)
        <tr>
          <td>{{ ! empty($filing['filed_on']) ? date('d/m/Y', strtotime($filing['filed_on'])) : '' }}</td>
          <td>{{ $filing['fta_reference'] ?? '' }}</td>
          <td>{{ ! empty($filing['filed_by']) ? fetchusername($filing['filed_by']) : '' }}</td>
          <td class="text-right">{{ $money((float) ($filing['boxes']['due'] ?? 0)) }}</td>
          <td class="text-right">{{ $money((float) ($filing['boxes']['recoverable'] ?? 0)) }}</td>
          <td class="text-right">{{ $money((float) ($filing['boxes']['net'] ?? 0)) }}</td>
          <td>{{ date('d/m/Y H:i', strtotime($filing['reopened_at'])) }} · {{ fetchusername($filing['reopened_by']) }}</td>
          <td>{{ $filing['reason'] ?? '' }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
  <p class="text-sm" style="opacity: .7;">Each earlier filing is kept as it was filed, with its boxes; marking the return as filed again freezes a new snapshot.</p>
@endif
