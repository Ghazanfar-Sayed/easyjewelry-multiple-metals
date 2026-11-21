{{-- PORT-ERA ADDITION: one line of partials/general-journal-form ($key, $line, $number, $error, $options). --}}
<tr class="gj-line {{ $error ? 'gj-line-invalid' : '' }}">
  <td class="gj-col-no"><span class="gj-line-no">{{ $number }}</span></td>
  <td>
    <span class="gj-cell-label">Account / party</span>
    <select class="gj-account" name="lines[{{ $key }}][account]" data-value="{{ $line['account'] }}" data-label="{{ $line['label'] }}" autocomplete="off" aria-label="Account or party">
      <option value="">Select account or party</option>{!! $options !!}
    </select>
    @if ($error) <div class="gj-field-error">{{ $error }}</div> @endif
  </td>
  <td class="gj-col-amt">
    <span class="gj-cell-label">Debit</span>
    <input type="text" class="form-control gj-amount gj-debit" name="lines[{{ $key }}][debit]" value="{{ $line['debit'] }}" placeholder="0.00" inputmode="decimal" autocomplete="off" aria-label="Debit">
  </td>
  <td class="gj-col-amt">
    <span class="gj-cell-label">Credit</span>
    <input type="text" class="form-control gj-amount gj-credit" name="lines[{{ $key }}][credit]" value="{{ $line['credit'] }}" placeholder="0.00" inputmode="decimal" autocomplete="off" aria-label="Credit">
  </td>
  <td class="gj-col-del">
    <button type="button" class="gj-remove" title="Remove line" aria-label="Remove line"><i class="fas fa-trash-alt"></i></button>
  </td>
</tr>
