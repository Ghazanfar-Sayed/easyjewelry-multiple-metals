{{--
    FTA plan F16: the register of voided tax documents (App\Support\VoidRegister) — shared by the panel
    (filament/pages/reports/voided-documents) and the classic page (pages/voideddocuments).
    Needs: $rows (VoidRegister::list()), $money (fn float → string).
--}}
<table class="table table-sm table-bordered table-striped w-full text-sm">
  <thead>
    <tr>
      <th class="text-left">Voided</th>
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
        <td class="text-right">{{ $row->currency }} {{ $money((float) $row->total) }}</td>
        <td class="text-right">{{ $money((float) $row->vat) }}</td>
        <td>{{ $row->reason }}</td>
        <td>{{ $row->username ?? $row->voided_by }}</td>
      </tr>
    @empty
      <tr><td colspan="11" class="text-center">No document was voided in this period.</td></tr>
    @endforelse
  </tbody>
</table>
<p class="text-sm" style="opacity: .7;">A voided document's number is never used again. The audit log of each document keeps it as it was when it was voided.</p>
