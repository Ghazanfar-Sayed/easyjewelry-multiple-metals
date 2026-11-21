{{-- E-invoicing register (B2): the status badge and Post button of a document's Classic VIEW page (header,
     next to Print / Audit Log / Void). $type: a PostedDocument type (invoice also for a debit note: the row
     decides), $row: the header row. Nothing when the document is not in the register (except the e-invoicing W3
     "Supplier e-invoice … received ✓" / "Waiting for the supplier's e-invoice" badge, EInvoiceReceivedUi::receivedState()). The Post button is
     there for a draft when the user has einvoice_post; it opens partials/einvoice-post-modal. --}}
@php
  $einvoiceType = $row ? \App\Support\PostedDocument::typeOfRow($type, $row) : null;
  $einvoiceBadge = $row ? \App\Support\EInvoiceUi::badge($einvoiceType, $row) : null;
  $einvoiceDoc = null;
  if ($einvoiceBadge !== null && ! \App\Support\PostedDocument::rowPosted($row) && \App\Services\EInvoice\PostingService::canPost()) {
      $einvoiceRow = \App\Support\EInvoiceUi::registerRow($einvoiceType, (int) $row->id);
      $einvoiceDoc = $einvoiceRow ? \App\Support\EInvoiceUi::confirmDoc($einvoiceRow) : null;
  }
  // e-invoicing W3: the received supplier (or customer self-billed) e-invoice matched to it, or "waiting"
  $einvoiceReceived = $row ? \App\Support\EInvoiceReceivedUi::receivedState($type, $row) : null;
@endphp
@if ($einvoiceBadge !== null)
  <span class="badge {{ \App\Support\EInvoiceUi::BADGE_CLASSES[$einvoiceBadge['status']] ?? 'badge-secondary' }} p-2 mr-1 align-middle ej-einvoice-badge"
        title="{{ $einvoiceBadge['tooltip'] }}" data-toggle="tooltip"><i class="fas {{ \App\Support\PostedDocument::rowPosted($row) ? 'fa-lock' : 'fa-file-invoice' }}"></i> {{ $einvoiceBadge['label'] }}</span>
  {{-- e-invoicing W0: what it goes out as, and what keeps a draft from being sent --}}
  @php($einvoiceSending = \App\Support\EInvoiceUi::sending($einvoiceType, (int) $row->id))
  <span class="badge badge-light p-2 mr-1 align-middle ej-einvoice-sent" title="Sent as{{ $einvoiceSending['note'] ? ' — '.$einvoiceSending['note'] : '' }}" data-toggle="tooltip">{{ $einvoiceSending['label'] }}</span>
  @if ($einvoiceSending['messages'] !== [])
    <span class="badge badge-warning p-2 mr-1 align-middle ej-einvoice-notready" data-toggle="tooltip" data-html="true"
          title="{{ implode('<br>', array_map('e', $einvoiceSending['messages'])) }}"><i class="fas fa-exclamation-triangle"></i> Not ready ({{ count($einvoiceSending['messages']) }})</span>
  @endif
  @if ($einvoiceDoc !== null)
    <button type="button" class="btn btn-danger ej-einvoice-post" data-einvoice-docs='@json([$einvoiceDoc])'><i class="fas fa-lock"></i> Post</button>
  @endif
  @once
    @push('scripts')
      @include('partials.einvoice-post-modal')
    @endpush
  @endonce
@endif
@if ($einvoiceReceived !== null)
  @php($einvoiceReceivedClass = $einvoiceReceived['state'] === 'received' ? 'badge-success ej-einvoice-received' : 'badge-warning ej-einvoice-waiting')
  @if ($einvoiceReceived['url'])
    <a href="{{ $einvoiceReceived['url'] }}" class="badge {{ $einvoiceReceivedClass }} p-2 mr-1 align-middle" title="{{ $einvoiceReceived['tooltip'] }}" data-toggle="tooltip"><i class="fas {{ $einvoiceReceived['state'] === 'received' ? 'fa-inbox' : 'fa-hourglass-half' }}"></i> {{ $einvoiceReceived['label'] }}</a>
  @else
    <span class="badge {{ $einvoiceReceivedClass }} p-2 mr-1 align-middle" title="{{ $einvoiceReceived['tooltip'] }}" data-toggle="tooltip"><i class="fas {{ $einvoiceReceived['state'] === 'received' ? 'fa-inbox' : 'fa-hourglass-half' }}"></i> {{ $einvoiceReceived['label'] }}</span>
  @endif
@endif
