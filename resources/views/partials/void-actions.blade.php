{{-- FTA plan R1.6: the Delete cell of a classic list of invoices / returns / bills — Void (QuickBooks:
     kept under its number at zero, partials/closing-date ejVoid) beside Delete, or the VOID mark.
     Delete is for an administrator only (2026-11-18): anyone else sees it disabled and voids.
     $row (the document row), $type (ajaxdelete type), $noun, $deleteClass, $disabled --}}
@if (\App\Support\VoidedDocument::rowVoided($row))
  <span class="badge badge-danger p-2" style="width:100%" title="{{ $row->void_reason }}">VOID</span>
@else
  <div class="btn-group" style="width:100%">
    <button type="button" class="btn btn-outline-danger btnvoid" title="Void: keep the number, every amount to zero" onclick="ejVoid({{ $type }}, {{ (int) $row->id }}, @js($noun))" {{ $disabled }}><i class="fas fa-ban"></i></button>
    @if (\App\Support\VoidedDocument::canDelete($type))
      <button type="button" id="{{ $row->id }}" class="btn btn-danger {{ $deleteClass }}" title="Delete" {{ $disabled }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
    @else
      <span class="btn btn-danger disabled ej-admin-delete" aria-disabled="true" style="cursor:not-allowed" title="{{ \App\Support\VoidedDocument::ADMIN_ONLY_DELETE }}"><i style="color:#ffffff" class="far fa-window-close"></i></span>
    @endif
  </div>
@endif
