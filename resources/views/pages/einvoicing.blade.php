{{-- E-invoicing register (B2, Pages\EinvoicingController; the panel's VAT Filing › E-Invoicing shows the same):
     tiles (drafts, due soon, overdue, posted this month — each filters the list), filters, the register sorted
     by deadline, View / Edit (drafts) / Post per row and "Post selected" for the ticked drafts. Posting opens
     partials/einvoice-post-modal. --}}
@extends('layouts.app')

@push('head')
<style>
  .ejei-tiles .info-box { cursor: pointer; transition: box-shadow .15s; min-height: 72px; }
  .ejei-tiles a { color: inherit; text-decoration: none; }
  .ejei-tiles a:hover .info-box, .ejei-tiles .active .info-box { box-shadow: 0 0 0 2px #007bff; }
  .ejei-table td, .ejei-table th { vertical-align: middle; white-space: nowrap; }
  .ejei-table td.ejei-wrap { white-space: normal; min-width: 180px; }
  .ejei-pill { font-size: 85%; padding: .35em .6em; border-radius: 1rem; }
  .ejei-muted { color: #6c757d; font-size: 85%; }
</style>
@endpush

@section('content')
  @php
    $accuracy = (int) cfg('amount_accuracy');
    $money = fn ($v) => number_format((float) $v, $accuracy);
    $status = $input['status'];
    $tileLink = fn (string $s, array $extra = []) => url('/einvoicing').'?'.http_build_query(array_filter($extra + [
        'direction' => $input['direction'], 'type' => $input['type'], 'status' => $s, 'fromdate' => $input['from'], 'todate' => $input['to'],
        'party' => $input['party'], 'branch' => $input['branch'], 'search' => $input['search'],
    ]));
    $result = session('einvoice_result');
  @endphp
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-8">
            <h1>E-Invoicing</h1>
            <span class="text-muted">Tax documents to post within {{ \App\Support\PostedDocument::DEADLINE_DAYS }} days of their date.
              Posted documents are final and ready to send to the FTA.</span>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      @if (! $enabled)
        <div class="callout callout-warning">
          <h5><i class="fas fa-power-off"></i> E-invoicing is off</h5>
          <p>E-invoicing is off — set the start date in <a href="{{ \App\Support\EInvoiceUi::settingsUrl() }}">General Settings › Tax</a>.
            Documents dated on or after it with VAT come into this register.</p>
        </div>
      @else
        <p class="text-muted mb-2"><i class="fas fa-calendar-check"></i> In the register from {{ date('d/m/Y', strtotime($startDate)) }}
          (<a href="{{ \App\Support\EInvoiceUi::settingsUrl() }}">General Settings › Tax</a>).</p>
      @endif

      @if ($result)
        <div class="alert {{ $result['failed'] === [] ? 'alert-success' : 'alert-warning' }} alert-dismissible">
          <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
          <strong>{{ count($result['posted']) }} posted, {{ count($result['failed']) }} refused.</strong>
          @if ($result['posted'] !== [])<div>Posted: {{ implode(', ', $result['posted']) }}</div>@endif
          @foreach ($result['failed'] as $message)<div><i class="fas fa-times-circle"></i> {{ $message }}</div>@endforeach
        </div>
      @endif

      <div class="row ejei-tiles">
        @foreach ([
          [\App\Support\PostedDocument::DRAFT, 'Drafts', 'bg-secondary', 'fa-file-alt', $tiles['draft']],
          [\App\Support\PostedDocument::DUE_SOON, 'Due soon', 'bg-warning', 'fa-hourglass-half', $tiles['due_soon']],
          [\App\Support\PostedDocument::OVERDUE, 'Overdue', 'bg-danger', 'fa-exclamation-triangle', $tiles['overdue']],
          ['posted_month', 'Posted this month', 'bg-success', 'fa-lock', $tiles['posted_this_month']],
        ] as [$key, $label, $bg, $icon, $count])
          <div class="col-6 col-md-3 {{ $status === $key ? 'active' : '' }}">
            <a href="{{ $tileLink($key) }}" class="ejei-tile" data-status="{{ $key }}">
              <div class="info-box">
                <span class="info-box-icon {{ $bg }}"><i class="fas {{ $icon }}"></i></span>
                <div class="info-box-content"><span class="info-box-text">{{ $label }}</span><span class="info-box-number">{{ $count }}</span></div>
              </div>
            </a>
          </div>
        @endforeach
      </div>

      <div class="card">
        <div class="card-body">
          <form method="get" action="{{ url('/einvoicing') }}" class="form-row align-items-end mb-3">
            {{-- e-invoicing W0: sales (we issue) / purchases (self-billed or received) --}}
            <div class="col-md-2 mb-2">
              <label class="mb-1">Direction</label>
              <select name="direction" class="form-control">
                <option value="">Sales and purchases</option>
                @foreach (\App\Support\EInvoiceUi::DIRECTIONS as $key => $label)
                  <option value="{{ $key }}" @selected($input['direction'] === $key)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2 mb-2">
              <label class="mb-1">Type</label>
              <select name="type" class="form-control">
                <option value="">All types</option>
                @foreach (\App\Support\EInvoiceUi::typeOptions($input['direction']) as $key => $label)
                  <option value="{{ $key }}" @selected($input['type'] === $key)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2 mb-2">
              <label class="mb-1">Status</label>
              <select name="status" class="form-control">
                @foreach (\App\Support\EInvoiceUi::STATUS_FILTERS as $key => $label)
                  <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2 mb-2">
              <label class="mb-1">From</label>
              <input type="date" name="fromdate" value="{{ $input['from'] }}" class="form-control">
            </div>
            <div class="col-md-2 mb-2">
              <label class="mb-1">To</label>
              <input type="date" name="todate" value="{{ $input['to'] }}" class="form-control">
            </div>
            <div class="col-md-2 mb-2">
              <label class="mb-1">Party</label>
              <select name="party" class="form-control">
                <option value="">All parties</option>
                @foreach ($parties as $id => $name)
                  <option value="{{ $id }}" @selected((int) $input['party'] === (int) $id)>{{ $name }}</option>
                @endforeach
              </select>
            </div>
            @if ($allBranches)
              <div class="col-md-2 mb-2">
                <label class="mb-1">Branch</label>
                <select name="branch" class="form-control">
                  <option value="">All</option>
                  @foreach (\App\Filament\Support\LegacyOptions::branches() as $id => $name)
                    <option value="{{ $id }}" @selected((int) $input['branch'] === (int) $id)>{{ $name }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="col-md-3 mb-2">
              <label class="mb-1">Search</label>
              <input type="search" name="search" value="{{ $input['search'] }}" class="form-control" placeholder="Number, party or TRN">
            </div>
            <div class="col-md-3 mb-2">
              <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Show</button>
              <a href="{{ url('/einvoicing') }}" class="btn btn-default">Reset</a>
            </div>
            <div class="col mb-2 text-right">
              <a href="{{ $tileLink($status, ['export' => 'xlsx']) }}" class="btn btn-success" title="Every document of these filters as an Excel file"><i class="fas fa-file-excel"></i> Excel</a>
              <a href="{{ $tileLink($status, ['export' => 'csv']) }}" class="btn btn-secondary" title="Every document of these filters as a CSV file"><i class="fas fa-file-csv"></i> CSV</a>
            </div>
          </form>

          @if ($canPost)
            <div class="mb-2">
              <button type="button" class="btn btn-danger" id="ejeiPostSelected" disabled><i class="fas fa-lock"></i> Post selected <span class="badge badge-light" id="ejeiSelectedCount">0</span></button>
              <span class="ejei-muted ml-2">Tick the drafts to post them together.</span>
            </div>
          @endif

          <div class="table-responsive">
            <table class="table table-sm table-hover table-striped ejei-table">
              <thead>
                <tr>
                  @if ($canPost)<th><input type="checkbox" id="ejeiAll" title="Select every draft on this page"></th>@endif
                  <th>Type</th>
                  <th>Number</th>
                  <th>Issue date</th>
                  <th>Deadline</th>
                  <th>Days left</th>
                  <th>Party</th>
                  <th>Description</th>
                  <th class="text-right">Net</th>
                  <th class="text-right">Making</th>
                  <th class="text-right">VAT</th>
                  <th class="text-right">Total</th>
                  <th>Status</th>
                  <th>Posted</th>
                  <th>Sent as</th>
                  <th>FTA</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                @forelse ($rows as $row)
                  @php
                    $draft = \App\Support\EInvoiceUi::isDraft($row);
                    [$pillLabel, $pillStatus, $pillTip] = \App\Support\EInvoiceUi::pill($row);
                    $doc = $draft && $canPost ? \App\Support\EInvoiceUi::confirmDoc($row) : null;
                    $itemTexts = \App\Support\EInvoiceUi::itemTexts($row->doc_type, (int) $row->doc_id);
                    $edit = $draft ? \App\Support\EInvoiceUi::editUrl($row->doc_type, (int) $row->doc_id) : null;
                  @endphp
                  <tr data-reg-key="{{ $row->reg_key }}">
                    @if ($canPost)
                      <td>@if ($doc)<input type="checkbox" class="ejei-check" value="{{ $doc['key'] }}" data-doc='@json($doc)'>@endif</td>
                    @endif
                    <td>{{ \App\Support\PostedDocument::LABELS[$row->doc_type] ?? $row->doc_type }}</td>
                    <td><a href="{{ \App\Support\EInvoiceUi::viewUrl($row->doc_type, (int) $row->doc_id) }}" class="font-weight-bold">{{ $row->doc_number }}</a></td>
                    <td>{{ date('d/m/Y', strtotime($row->issue_date)) }}</td>
                    <td>{{ date('d/m/Y', strtotime($row->deadline)) }}</td>
                    <td class="{{ $draft && (int) $row->days_left < 0 ? 'text-danger font-weight-bold' : ($draft && (int) $row->days_left <= \App\Support\PostedDocument::DUE_SOON_DAYS ? 'text-warning font-weight-bold' : '') }}">
                      {{ $draft ? \App\Support\EInvoiceUi::daysLeftText((int) $row->days_left) : '—' }}</td>
                    <td class="ejei-wrap">{{ $row->party_name }}@if ($row->party_trn !== '')<div class="ejei-muted">TRN {{ $row->party_trn }}</div>@endif</td>
                    {{-- what it is for: the items with their gross weight, an expense's memo --}}
                    <td class="ejei-wrap" style="min-width: 240px" @if (count($itemTexts) > \App\Support\EInvoiceUi::ITEMS_SHOWN) title="{{ implode(' • ', $itemTexts) }}" data-toggle="tooltip" @endif>
                      @foreach (\App\Support\EInvoiceUi::itemTexts($row->doc_type, (int) $row->doc_id, \App\Support\EInvoiceUi::ITEMS_SHOWN) as $itemText)<div>{{ $itemText }}</div>@endforeach
                    </td>
                    <td class="text-right">{{ $money($row->net) }}</td>
                    <td class="text-right">{{ $row->making === null ? '—' : $money($row->making) }}</td>
                    <td class="text-right">{{ $money($row->vat) }}@if ($row->vat_base)<div class="ejei-muted">{{ \App\Support\EInvoiceUi::vatBaseText($row->vat_base) }}</div>@endif</td>
                    <td class="text-right">{{ $money($row->total) }}</td>
                    <td><span class="badge ejei-pill {{ \App\Support\EInvoiceUi::BADGE_CLASSES[$pillStatus] ?? 'badge-secondary' }}" @if ($pillTip) title="{{ $pillTip }}" data-toggle="tooltip" @endif>{{ $pillLabel }}</span></td>
                    <td>@if ($row->posted_at){{ $row->posted_by_name }}<div class="ejei-muted">{{ date('d/m/Y H:i', strtotime($row->posted_at)) }}</div>@endif</td>
                    {{-- e-invoicing W0: what the document goes out as, and what keeps a draft from being sent --}}
                    @php($sending = \App\Support\EInvoiceUi::sending($row->doc_type, (int) $row->doc_id))
                    <td class="ejei-wrap">
                      <span class="{{ $sending['target'] ? '' : 'ejei-muted' }}" @if ($sending['note']) title="{{ $sending['note'] }}" data-toggle="tooltip" @endif>{{ $sending['label'] }}</span>
                      {{-- e-invoicing W3: received from the supplier — its e-invoice matched (✓ received) or still waiting --}}
                      @php($receivedCell = $sending['target'] === null ? \App\Support\EInvoiceReceivedUi::registerCell($row->doc_type, (int) $row->doc_id) : null)
                      @if ($receivedCell !== null)
                        <span class="badge {{ $receivedCell === 'waiting' ? 'badge-warning ej-einvoice-waiting' : 'badge-success ej-einvoice-received' }} ml-1">{{ $receivedCell }}</span>
                      @endif
                      @if ($sending['note'])<div class="ejei-muted ejei-provider-note">{{ $sending['note'] }}</div>@endif
                      @if ($draft && $sending['messages'] !== [])
                        <details class="ejei-notready">
                          <summary><span class="badge badge-warning" title="{{ implode(' • ', $sending['messages']) }}" data-toggle="tooltip"><i class="fas fa-exclamation-triangle"></i> Not ready ({{ count($sending['messages']) }})</span></summary>
                          <ul class="mb-0 pl-3 small">@foreach ($sending['messages'] as $sendingMessage)<li>{{ $sendingMessage }}</li>@endforeach</ul>
                        </details>
                      @endif
                    </td>
                    <td>{{ $row->fta_status ? (\App\Support\EInvoiceUi::FTA_LABELS[$row->fta_status] ?? $row->fta_status) : '' }}</td>
                    <td class="text-right">
                      <a href="{{ \App\Support\EInvoiceUi::viewUrl($row->doc_type, (int) $row->doc_id) }}" class="btn btn-sm btn-primary" title="View"><i class="fas fa-eye"></i></a>
                      @if ($edit)<a href="{{ $edit }}" class="btn btn-sm btn-warning" title="Edit (drafts only)"><i class="fas fa-edit" style="color:#fff"></i></a>@endif
                      @if ($doc)<button type="button" class="btn btn-sm btn-danger ejei-post" data-einvoice-docs='@json([$doc])'><i class="fas fa-lock"></i> Post</button>@endif
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="{{ $canPost ? 17 : 16 }}" class="text-center text-muted py-4">
                    {{ $status === 'needs' ? 'Nothing to post: every document in the register is posted.' : 'No document in the register matches these filters.' }}</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          {{ $rows->links('pagination::bootstrap-4') }}
        </div>
      </div>
    </section>
  </div>

  @if ($canPost)
    @include('partials.einvoice-post-modal')
  @endif
@endsection

@push('scripts')
<script>
$(function () {
  var accuracy = @json($accuracy);
  function selected() { return $('.ejei-check:checked').map(function () { return $(this).data('doc'); }).get(); }
  function refresh() {
    var n = $('.ejei-check:checked').length;
    $('#ejeiSelectedCount').text(n);
    $('#ejeiPostSelected').prop('disabled', n === 0);
  }
  $(document).on('change', '.ejei-check', refresh);
  $('#ejeiAll').on('change', function () { $('.ejei-check').prop('checked', this.checked); refresh(); });
  $('#ejeiPostSelected').on('click', function () {
    var docs = selected(), vat = 0, total = 0;
    $.each(docs, function (i, d) { vat += Number(d.vat_raw) || 0; total += Number(d.total_raw) || 0; });
    var fmt = function (v) { return v.toLocaleString('en-US', { minimumFractionDigits: accuracy, maximumFractionDigits: accuracy }); };
    window.ejEinvoicePost(docs, { vat: fmt(vat), total: fmt(total) });
  });
  $('[data-toggle="tooltip"]').tooltip && $('[data-toggle="tooltip"]').tooltip();
});
</script>
@endpush
