{{-- PORT-ERA ADDITION: one line of partials/general-journal-form ($key, $line, $number, $error, $options), like the item rows of enterexpense. --}}
<tr class="gj-line {{ $error ? 'gj-line-invalid table-danger' : '' }}">
  <td><b class="gj-line-no">{{ $number }}</b></td>
  <td>
    <select class="gj-account" name="lines[{{ $key }}][account]" data-value="{{ $line['account'] }}" data-label="{{ $line['label'] }}" autocomplete="off" aria-label="Account or party" style="width:100%">
      <option value="">Select Account / Party</option>{!! $options !!}
    </select>
    @if ($error) <small class="text-danger">{{ $error }}</small> @endif
  </td>
  <td>
    <input type="text" class="form-control gj-amount gj-debit" name="lines[{{ $key }}][debit]" value="{{ $line['debit'] }}" placeholder="Debit" inputmode="decimal" autocomplete="off" aria-label="Debit">
  </td>
  <td>
    <input type="text" class="form-control gj-amount gj-credit" name="lines[{{ $key }}][credit]" value="{{ $line['credit'] }}" placeholder="Credit" inputmode="decimal" autocomplete="off" aria-label="Credit">
  </td>
  <td>
    <button type="button" class="btn btn-danger gj-remove" title="Remove line" aria-label="Remove line" style="width:100%"><i class="fas fa-trash"></i></button>
  </td>
</tr>
