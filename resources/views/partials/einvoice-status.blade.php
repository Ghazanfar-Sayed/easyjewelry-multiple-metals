{{-- E-invoicing register (B2): the status badge and Post button of a document's Classic VIEW page (header,
     next to Print / Audit Log / Void). $type: a PostedDocument type (invoice also for a debit note: the row
     decides), $row: the header row. Nothing when the document is not in the register. The Post button is
     there for a draft when the user has einvoice_post; it opens partials/einvoice-post-modal. --}}
@php
  $einvoiceType = $row ? \App\Support\PostedDocument::typeOfRow($type, $row) : null;
  $einvoiceBadge = $row ? \App\Support\EInvoiceUi::badge($einvoiceType, $row) : null;
  $einvoiceDoc = null;
  if ($einvoiceBadge !== null && ! \App\Support\PostedDocument::rowPosted($row) && \App\Services\EInvoice\PostingService::canPost()) {
      $einvoiceRow = \App\Support\EInvoiceUi::registerRow($einvoiceType, (int) $row->id);
      $einvoiceDoc = $einvoiceRow ? \App\Support\EInvoiceUi::confirmDoc($einvoiceRow) : null;
  }
@endphp
@if ($einvoiceBadge !== null)
  <span class="badge {{ \App\Support\EInvoiceUi::BADGE_CLASSES[$einvoiceBadge['status']] ?? 'badge-secondary' }} p-2 mr-1 align-middle ej-einvoice-badge"
        title="{{ $einvoiceBadge['tooltip'] }}" data-toggle="tooltip"><i class="fas {{ \App\Support\PostedDocument::rowPosted($row) ? 'fa-lock' : 'fa-file-invoice' }}"></i> {{ $einvoiceBadge['label'] }}</span>
  @if ($einvoiceDoc !== null)
    <button type="button" class="btn btn-danger ej-einvoice-post" data-einvoice-docs='@json([$einvoiceDoc])'><i class="fas fa-lock"></i> Post</button>
  @endif
  @once
    @push('scripts')
      @include('partials.einvoice-post-modal')
    @endpush
  @endonce
@endif
