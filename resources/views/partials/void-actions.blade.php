{{-- FTA plan R1.6: the Delete cell of a classic list of invoices / returns / bills — Void (QuickBooks:
     kept under its number at zero, partials/closing-date ejVoid) beside Delete, or the VOID mark.
     Delete is for an administrator only (2026-11-18): anyone else sees it disabled and voids.
     $row (the document row), $type (ajaxdelete type), $noun, $deleteClass, $disabled

     With 'onViewPage' => true (2026-11-18): the Void button of the document's classic VIEW page, in its
     header — for a user with the list's delete permission (AjaxController::DELETE_PERMISSIONS, which
     POST /ajax/ajaxvoid checks), greyed out on the rows the list greys out, nothing once voided (the
     VOID banner says so). The page reloads after voiding. A view page has no Delete.
     E-invoicing register: a posted document has neither Void nor Delete (final for everyone). --}}
@if (! empty($onViewPage))
  @if ($row && ! \App\Support\VoidedDocument::rowVoided($row) && ! \App\Support\PostedDocument::rowPosted($row) && \App\Support\LegacyAccess::can(\App\Http\Controllers\Ajax\AjaxController::DELETE_PERMISSIONS[$type] ?? []))
    @php
      // the list's rule for its Edit / Void / Delete cell: viewinvoices + viewpurchasereturns grey them out
      // for role 2, viewbills + viewsalesreturns while the document's tagged stock is still in (validateeditanddeletein)
      $voidDisabled = match ((int) $type) {
          16 => validateeditanddeletein(1, $row->id),
          21 => validateeditanddeletein(7, $row->id),
          default => \App\Support\Legacy::role() === 2,
      } ? 'disabled' : '';
    @endphp
    <button type="button" class="btn btn-danger btnvoid" title="Void: keep the number, every amount to zero" onclick="ejVoid({{ $type }}, {{ (int) $row->id }}, @js($noun))" {{ $voidDisabled }}><i class="fas fa-ban"></i> Void</button>
  @endif
@elseif (\App\Support\VoidedDocument::rowVoided($row))
  <span class="badge badge-danger p-2" style="width:100%" title="{{ $row->void_reason }}">VOID</span>
@elseif (\App\Support\PostedDocument::rowPosted($row))
  {{-- e-invoicing register: posted is final for everyone: no Void, no Delete --}}
  <span class="badge badge-primary p-2" style="width:100%" title="Posted for e-invoicing: final. Correct it with a credit note / debit note.">POSTED</span>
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
