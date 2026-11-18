{{-- FTA plan R1.6: the Delete cell of a classic list of invoices / returns / bills — Void (QuickBooks:
     kept under its number at zero, partials/closing-date ejVoid) beside Delete, or the VOID mark.
     $row (the document row), $type (ajaxdelete type), $noun, $deleteClass, $disabled --}}
@if (\App\Support\VoidedDocument::rowVoided($row))
  <span class="badge badge-danger p-2" style="width:100%" title="{{ $row->void_reason }}">VOID</span>
@else
  <div class="btn-group" style="width:100%">
    <button type="button" class="btn btn-outline-danger btnvoid" title="Void: keep the number, every amount to zero" onclick="ejVoid({{ $type }}, {{ (int) $row->id }}, @js($noun))" {{ $disabled }}><i class="fas fa-ban"></i></button>
    <button type="button" id="{{ $row->id }}" class="btn btn-danger {{ $deleteClass }}" title="Delete" {{ $disabled }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
  </div>
@endif
