{{--
    FTA plan F16: the register of voided tax documents and deleted transactions (App\Support\VoidRegister),
    the table of the classic page (pages/voideddocuments).
    Needs: $rows (VoidRegister::list()), $money (fn float → string).
--}}
<table class="table table-sm table-bordered table-striped w-full text-sm">
  <thead>
    <tr>
      <th class="text-left">When</th>
      <th class="text-left">Document</th>
      <th class="text-left">Number</th>
      <th class="text-left">Kept as</th>
      <th class="text-left">Date</th>
      <th class="text-left">Party</th>
      <th class="text-left">Branch</th>
      <th class="text-right">Total</th>
      <th class="text-right">VAT</th>
      <th class="text-left">Reason</th>
      <th class="text-left">By</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($rows as $row)
      <tr>
        <td>{{ date('d/m/Y H:i', strtotime($row->voided_at)) }}</td>
        <td>{{ \App\Support\VoidRegister::label($row->kind) }}</td>
        <td><strong>{{ $row->number }}</strong></td>
        <td>{{ \App\Support\VoidRegister::status($row) }}</td>
        <td>{{ $row->document_date ? date('d/m/Y', strtotime($row->document_date)) : '' }}</td>
        <td>{{ $row->party_name }}</td>
        <td>{{ $row->branch ? (fetchbranchname($row->branch) ?: $row->branch) : '' }}</td>
        <td class="text-right">{{ \App\Support\VoidRegister::amount($row) }}</td>
        <td class="text-right">{{ \App\Support\VoidRegister::isDocument($row->kind) || (float) $row->vat != 0.0 ? $money((float) $row->vat) : '' }}</td>
        <td>{{ $row->reason }}</td>
        <td>{{ $row->username ?? $row->voided_by }}</td>
      </tr>
    @empty
      <tr><td colspan="11" class="text-center">Nothing was voided or deleted in this period.</td></tr>
    @endforelse
  </tbody>
</table>
<p class="text-sm" style="opacity: .7;">The number of a voided or deleted document is never used again. The audit log keeps it as it was.</p>
