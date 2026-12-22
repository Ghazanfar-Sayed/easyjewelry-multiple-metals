{{-- E-invoicing W3, "Received e-invoices" (Pages\EinvoicereceivedController; the panel's VAT Filing › Received e-invoices
     shows the same): connection badge + Fetch now / Upload e-invoice XML / Test connection, tiles, tabs For review /
     Matched / Ignored / Purchases without a received e-invoice, the list with its best match, and the detail modal
     (?show=ID) with the lines, the candidates (Match, differences to accept), Create, Set supplier, Ignore, Restore,
     Unmatch, Download XML and the history. --}}
@extends('layouts.app')

@push('head')
<style>
  .ejr-tiles .info-box { cursor: pointer; transition: box-shadow .15s; min-height: 72px; }
  .ejr-tiles a { color: inherit; text-decoration: none; }
  .ejr-tiles a:hover .info-box, .ejr-tiles .active .info-box { box-shadow: 0 0 0 2px #007bff; }
  .ejr-table td, .ejr-table th { vertical-align: middle; white-space: nowrap; }
  .ejr-table td.ejr-wrap { white-space: normal; min-width: 180px; }
  .ejr-pill { font-size: 85%; padding: .35em .6em; border-radius: 1rem; }
  .ejr-muted { color: #6c757d; font-size: 85%; }
  .ejr-conn { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
</style>
@endpush

@section('content')
  @php
    $UI = \App\Support\EInvoiceReceivedUi::class;
    $M = \App\Services\EInvoice\Inbound\InboundMatcher::class;
    $tab = $input['tab'];
    $money = fn ($v) => $UI::money($v);
    $query = fn (array $extra = []) => array_filter($extra + [
        'tab' => $tab, 'kind' => $input['kind'], 'party' => $input['party'], 'fromdate' => $input['from'], 'todate' => $input['to'],
        'search' => $input['search'], 'unknown' => $input['unknown'] ? 1 : null, 'old' => $input['old'] ? 1 : null,
    ], fn ($v) => $v !== null && $v !== '' && $v !== false);
    $link = fn (array $extra = []) => url('/einvoicereceived').'?'.http_build_query($query($extra));
  @endphp
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1>Received e-invoices</h1>
            <span class="text-muted">E-invoices your suppliers sent through the e-invoicing provider (or that you uploaded).
              Match each one to your bill, expense or return, create it from the e-invoice, or ignore it.</span>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      {{-- the connection --}}
      <div class="card card-outline card-primary">
        <div class="card-body py-2 ejr-conn" id="ejrConnection">
          <span><i class="fas fa-plug"></i> <strong>{{ $connection['label'] }}</strong></span>
          <span class="badge ejr-pill {{ $connection['mode_class'] }} ejr-mode" data-mode="{{ $connection['mode'] }}">{{ $connection['mode_label'] }}</span>
          <span class="ejr-muted">Taxpayer ID: {{ $connection['taxpayer_id'] ?? '—' }}</span>
          <span class="ejr-muted">Last fetched: {{ $connection['last_sync_text'] }}</span>
          @if (! $connection['configured'])
            <a href="{{ $UI::settingsUrl() }}" class="ejr-muted">Set up in General Settings › Tax › E-invoicing</a>
          @endif
          @if ($canManage)
            <span class="ml-auto d-flex flex-wrap" style="gap:.5rem">
              <form method="post" action="{{ url('/einvoicereceivedfetch') }}">@csrf
                <button type="submit" class="btn btn-sm btn-primary" id="ejrFetch"><i class="fas fa-sync"></i> Fetch now</button></form>
              <button type="button" class="btn btn-sm btn-default" data-toggle="modal" data-target="#ejrUploadModal" id="ejrUploadOpen"><i class="fas fa-file-upload"></i> Upload e-invoice XML</button>
              <form method="post" action="{{ url('/einvoicereceivedtest') }}">@csrf
                <button type="submit" class="btn btn-sm btn-default" id="ejrTest"><i class="fas fa-stethoscope"></i> Test connection</button></form>
            </span>
          @endif
        </div>
      </div>

      {{-- tiles --}}
      <div class="row ejr-tiles">
        @foreach ([
          ['for_review', 'For review', 'bg-info', 'fa-inbox', ['tab' => 'new'], $tab === 'new' && ! $input['old'] && ! $input['unknown']],
          ['matched', 'Matched', 'bg-success', 'fa-link', ['tab' => 'matched'], $tab === 'matched'],
          ['ignored', 'Ignored', 'bg-secondary', 'fa-eye-slash', ['tab' => 'ignored'], $tab === 'ignored'],
          ['unmatched_old', 'Waiting > '.$M::OLD_DAYS.' days', 'bg-warning', 'fa-hourglass-half', ['tab' => 'new', 'old' => 1], $tab === 'new' && $input['old']],
          ['unknown_suppliers', 'Unknown suppliers', 'bg-danger', 'fa-user-plus', ['tab' => 'new', 'unknown' => 1], $tab === 'new' && $input['unknown']],
          ['without_received', 'Purchases without a received e-invoice', 'bg-dark', 'fa-file-excel', ['tab' => 'waiting'], $tab === 'waiting'],
        ] as [$key, $label, $bg, $icon, $q, $active])
          <div class="col-6 col-md-4 col-xl-2 {{ $active ? 'active' : '' }}">
            <a href="{{ url('/einvoicereceived').'?'.http_build_query($q) }}" class="ejr-tile" data-tile="{{ $key }}">
              <div class="info-box">
                <span class="info-box-icon {{ $bg }}"><i class="fas {{ $icon }}"></i></span>
                <div class="info-box-content"><span class="info-box-text" style="white-space:normal">{{ $label }}</span><span class="info-box-number">{{ $tiles[$key] }}</span></div>
              </div>
            </a>
          </div>
        @endforeach
      </div>

      <div class="card">
        <div class="card-header p-0 border-bottom-0">
          <ul class="nav nav-tabs">
            @foreach ($UI::TABS as $key => $label)
              <li class="nav-item"><a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ url('/einvoicereceived').'?tab='.$key }}">{{ $label }}
                <span class="badge badge-light">{{ ['new' => $tiles['for_review'], 'matched' => $tiles['matched'], 'ignored' => $tiles['ignored'], 'waiting' => $tiles['without_received']][$key] }}</span></a></li>
            @endforeach
          </ul>
        </div>
        <div class="card-body">
          <form method="get" action="{{ url('/einvoicereceived') }}" class="form-row align-items-end mb-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if ($tab !== 'waiting')
              <div class="col-md-2 mb-2">
                <label class="mb-1">Kind</label>
                <select name="kind" class="form-control">
                  <option value="">All kinds</option>
                  @foreach ($UI::KIND_LABELS as $key => $label)
                    <option value="{{ $key }}" @selected($input['kind'] === $key)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="col-md-2 mb-2">
              <label class="mb-1">Supplier</label>
              <select name="party" class="form-control">
                <option value="">All</option>
                @foreach ($filterParties as $id => $name)
                  <option value="{{ $id }}" @selected((int) $input['party'] === (int) $id)>{{ $name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2 mb-2"><label class="mb-1">From</label><input type="date" name="fromdate" value="{{ $input['from'] }}" class="form-control"></div>
            <div class="col-md-2 mb-2"><label class="mb-1">To</label><input type="date" name="todate" value="{{ $input['to'] }}" class="form-control"></div>
            <div class="col-md-2 mb-2">
              <label class="mb-1">Search</label>
              <input type="search" name="search" value="{{ $input['search'] }}" class="form-control" placeholder="Number, supplier or TRN">
            </div>
            @if ($tab === 'new')
              <div class="col-md-1 mb-2"><label class="mb-1 d-block">&nbsp;</label>
                <label style="font-weight:normal"><input type="checkbox" name="unknown" value="1" @checked($input['unknown'])> Unknown only</label></div>
            @endif
            <div class="col-md-2 mb-2">
              <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Show</button>
              <a href="{{ url('/einvoicereceived').'?tab='.$tab }}" class="btn btn-default">Reset</a>
            </div>
            <div class="col mb-2 text-right">
              @include('partials.column-picker', ['table' => $tab === 'waiting' ? '#ejrWaiting' : '#ejrList',
                'storage' => 'ej.columns.einvoicereceived.'.($tab === 'waiting' ? 'waiting' : 'list'), 'columns' => \App\Services\EInvoice\EInvoiceExport::receivedColumns($tab)])
              <a href="{{ $link(['export' => 'xlsx']) }}" class="btn btn-success ej-export-link" title="Every document of these filters as an Excel file, with the columns shown"><i class="fas fa-file-excel"></i> Excel</a>
              <a href="{{ $link(['export' => 'csv']) }}" class="btn btn-secondary ej-export-link" title="Every document of these filters as a CSV file, with the columns shown"><i class="fas fa-file-csv"></i> CSV</a>
            </div>
          </form>

          <div class="table-responsive">
            @if ($tab === 'waiting')
              <p class="ejr-muted mb-2">Bills, expenses and purchase returns with VAT dated from the e-invoicing start date that the supplier
                issues (no self-billing) and no received e-invoice is matched to. Input VAT needs a valid tax invoice.</p>
              <table class="table table-sm table-hover table-striped ejr-table" id="ejrWaiting">
                <thead><tr><th data-col="doc_type">Type</th><th data-col="doc_number">Number</th><th data-col="issue_date">Date</th><th data-col="party_name">Supplier</th>
                  <th data-col="net" class="text-right">Net</th><th data-col="vat" class="text-right">VAT</th><th data-col="total" class="text-right">Total</th><th data-col="days_waiting">Days waiting</th><th></th></tr></thead>
                <tbody>
                  @forelse ($rows as $row)
                    <tr>
                      <td data-col="doc_type">{{ \App\Support\PostedDocument::LABELS[$row->doc_type] ?? $row->doc_type }}</td>
                      <td data-col="doc_number"><a href="{{ \App\Support\EInvoiceUi::viewUrl($row->doc_type, (int) $row->doc_id) }}" class="font-weight-bold">{{ $row->doc_number }}</a></td>
                      <td data-col="issue_date">{{ $UI::date($row->issue_date) }}</td>
                      <td data-col="party_name" class="ejr-wrap">{{ $row->party_name }}@if (($row->party_trn ?? '') !== '')<div class="ejr-muted">TRN {{ $row->party_trn }}</div>@endif</td>
                      <td data-col="net" class="text-right">{{ $money($row->net) }}</td>
                      <td data-col="vat" class="text-right">{{ $money($row->vat) }}</td>
                      <td data-col="total" class="text-right">{{ $money($row->total) }}</td>
                      @php $waited = (int) floor((time() - strtotime($row->issue_date)) / 86400); @endphp
                      <td data-col="days_waiting" class="{{ $waited > $M::OLD_DAYS ? 'text-warning font-weight-bold' : '' }}">{{ $waited }} day{{ $waited === 1 ? '' : 's' }}</td>
                      <td class="text-right"><a href="{{ \App\Support\EInvoiceUi::viewUrl($row->doc_type, (int) $row->doc_id) }}" class="btn btn-sm btn-primary"><i class="fas fa-eye"></i> View</a></td>
                    </tr>
                  @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">
                      {{ \App\Support\PostedDocument::startDate() === null ? 'E-invoicing is off — set the start date in General Settings › Tax.' : 'Every purchase in the register has its supplier\'s e-invoice.' }}</td></tr>
                  @endforelse
                </tbody>
              </table>
            @else
              <table class="table table-sm table-hover table-striped ejr-table" id="ejrList">
                <thead>
                  <tr>
                    <th data-col="received_at">Received</th><th data-col="doc_kind">Kind</th><th data-col="seller_name">From</th><th data-col="number">Their number</th>
                    <th data-col="issue_date">Issue date</th><th data-col="due_date">Due date</th><th data-col="currency">Currency</th>
                    <th data-col="net" class="text-right">Net</th><th data-col="vat" class="text-right">VAT</th><th data-col="total" class="text-right">Total</th>
                    <th data-col="best">{{ $tab === 'matched' ? 'Matched to' : ($tab === 'ignored' ? 'Reason' : 'Best match') }}</th><th></th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($rows as $row)
                    @php
                      $best = $tab === 'new' ? $UI::bestMatch($row) : null;
                      $matched = $tab === 'matched' ? $UI::matchedDoc($row) : null;
                      $sales = $M::isSales($row->doc_kind);
                    @endphp
                    <tr data-inbound="{{ $row->id }}">
                      <td data-col="received_at">{{ date('d/m/Y H:i', strtotime($row->received_at)) }}<div class="ejr-muted">{{ $row->source === 'upload' ? 'Uploaded' : 'Provider' }}</div></td>
                      <td data-col="doc_kind">{{ $UI::kindLabel($row->doc_kind) }}@if ($sales)<div class="ejr-muted">from a customer</div>@endif</td>
                      <td data-col="seller_name" class="ejr-wrap">{{ $row->party_name ?: $row->seller_name }}
                        @if ($row->party_id === null)<span class="badge badge-danger ejr-pill ejr-new-party">New {{ $M::partyWord($row->doc_kind) }}</span>@endif
                        @if ($row->seller_trn)<div class="ejr-muted">TRN {{ $row->seller_trn }}</div>@endif</td>
                      <td data-col="number" class="font-weight-bold">{{ $row->number }}</td>
                      <td data-col="issue_date">{{ $UI::date($row->issue_date) }}</td>
                      <td data-col="due_date">{{ $UI::date($row->due_date) }}</td>
                      <td data-col="currency">{{ $row->currency }}</td>
                      <td data-col="net" class="text-right">{{ $money($row->net) }}</td>
                      <td data-col="vat" class="text-right">{{ $money($row->vat) }}</td>
                      <td data-col="total" class="text-right">{{ $money($row->total) }}</td>
                      <td data-col="best">
                        @if ($tab === 'new')
                          @if ($best)
                            {{ $best['number'] }} <span class="badge ejr-pill {{ $UI::scoreColor($best['score'])[1] }}" title="{{ implode(' • ', $best['reasons']) }}" data-toggle="tooltip">{{ $best['score'] }}%</span>
                          @else
                            <span class="ejr-muted">No match</span>
                          @endif
                        @elseif ($matched)
                          <a href="{{ $matched['url'] }}">{{ $matched['number'] }}</a><div class="ejr-muted">{{ $matched['type_label'] }}, {{ $UI::date(substr((string) $row->matched_at, 0, 10)) }}</div>
                        @else
                          <span class="ejr-muted">{{ $row->ignore_reason }}</span>
                        @endif
                      </td>
                      <td class="text-right">
                        <a href="{{ $link(['show' => $row->id]) }}" class="btn btn-sm {{ $tab === 'new' && $canManage ? 'btn-primary' : 'btn-default' }} ejr-open">
                          @if ($tab === 'new' && $canManage)<i class="fas fa-link"></i> Match / Add @else<i class="fas fa-eye"></i> Details @endif</a>
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="12" class="text-center text-muted py-4">
                      {{ $tab === 'new' ? 'Nothing to review: every received e-invoice is matched or ignored.' : 'No received e-invoice here.' }}</td></tr>
                  @endforelse
                </tbody>
              </table>
            @endif
          </div>
          {{ $rows->links('pagination::bootstrap-4') }}
        </div>
      </div>
    </section>
  </div>

  {{-- upload --}}
  @if ($canManage)
    <div class="modal fade" id="ejrUploadModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <form method="post" action="{{ url('/einvoicereceivedupload') }}" enctype="multipart/form-data" class="modal-content">
          @csrf
          <div class="modal-header"><h5 class="modal-title">Upload e-invoice XML</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>
          <div class="modal-body">
            <p class="ejr-muted">A PINT-AE (UBL) invoice or credit note a supplier e-mailed you, addressed to your TRN. Up to {{ $maxMb }} MB.</p>
            <input type="file" name="xmlfile" accept=".xml,application/xml,text/xml" class="form-control-file" required>
          </div>
          <div class="modal-footer"><button type="submit" class="btn btn-primary"><i class="fas fa-file-upload"></i> Upload</button></div>
        </form>
      </div>
    </div>
  @endif

  {{-- the detail of one received e-invoice --}}
  @if ($detail)
    @php
      $d = $detail['row'];
      $word = $M::partyWord($d->doc_kind);
      $addr = $d->seller_address ?? [];
      $back = $link(['show' => null, 'confirm' => null]);
    @endphp
    <div class="modal fade" id="ejrDetail" tabindex="-1" role="dialog" aria-hidden="true" data-back="{{ $back }}">
      <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ $UI::kindLabel($d->doc_kind) }} {{ $d->number }}
              <span class="badge ejr-pill {{ $UI::STATUS_COLORS[$d->status][1] ?? 'badge-secondary' }}">{{ $M::STATUS_LABELS[$d->status] ?? $d->status }}</span></h5>
            <a href="{{ $back }}" class="close" aria-label="Close"><span aria-hidden="true">&times;</span></a>
          </div>
          <div class="modal-body">
            <div class="row">
              <div class="col-md-6">
                <h6 class="text-muted text-uppercase small">{{ $M::isSales($d->doc_kind) ? 'Customer (issued it, self-billing)' : 'Supplier' }}</h6>
                <div class="font-weight-bold">{{ $d->seller_name }}
                  @if ($d->party_id === null)<span class="badge badge-danger ejr-pill">New {{ $word }}</span>@else<span class="ejr-muted">= {{ $d->party_name }}</span>@endif</div>
                @if ($d->seller_trn)<div>TRN {{ $d->seller_trn }}</div>@endif
                @if ($d->seller_peppol_id)<div class="ejr-muted">Peppol ID {{ $d->seller_peppol_id }}</div>@endif
                <div class="ejr-muted">{{ implode(', ', array_filter([$addr['street'] ?? null, $addr['city'] ?? null, $addr['emirate'] ?? null, $addr['country'] ?? null])) }}</div>
              </div>
              <div class="col-md-6">
                <table class="table table-sm mb-0">
                  <tr><th>Issue date</th><td>{{ $UI::date($d->issue_date) }}</td><th>Due date</th><td>{{ $UI::date($d->due_date) }}</td></tr>
                  @if ($d->previous_number)<tr><th>Credits invoice</th><td colspan="3">{{ $d->previous_number }}</td></tr>@endif
                  <tr><th>Received</th><td>{{ date('d/m/Y H:i', strtotime($d->received_at)) }}</td><th>Source</th><td>{{ $d->source === 'upload' ? 'Uploaded XML' : \App\Services\EInvoice\Provider\ProviderFactory::labelOf($d->provider) }}</td></tr>
                  @if ($d->status === 'ignored')<tr><th>Ignored</th><td colspan="3">{{ $d->ignore_reason }}</td></tr>@endif
                </table>
              </div>
            </div>

            <table class="table table-sm table-striped mt-3" id="ejrLines">
              <thead><tr><th>Description</th><th class="text-right">Qty</th><th>Unit</th><th class="text-right">Unit price</th><th class="text-right">Net</th><th class="text-right">VAT %</th><th class="text-right">VAT</th></tr></thead>
              <tbody>
                @forelse ($d->lines as $line)
                  <tr><td>{{ $line['description'] ?? '' }}</td>
                    <td class="text-right">{{ rtrim(rtrim(number_format((float) ($line['quantity'] ?? 0), 3, '.', ''), '0'), '.') }}</td>
                    <td>{{ $line['unit_code'] ?? '' }}</td>
                    <td class="text-right">{{ $money($line['unit_price'] ?? 0) }}</td>
                    <td class="text-right">{{ $money($line['net'] ?? 0) }}</td>
                    <td class="text-right">{{ ($line['vat_category'] ?? '') }} {{ rtrim(rtrim(number_format((float) ($line['vat_rate'] ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                    <td class="text-right">{{ $money($line['vat'] ?? 0) }}</td></tr>
                @empty
                  <tr><td colspan="7" class="text-muted">No lines were sent.</td></tr>
                @endforelse
              </tbody>
              <tfoot>
                <tr><th colspan="4" class="text-right">Totals ({{ $d->currency }})</th><th class="text-right">{{ $money($d->net) }}</th><th></th><th class="text-right">{{ $money($d->vat) }}</th></tr>
                <tr><th colspan="6" class="text-right">Total</th><th class="text-right">{{ $money($d->total) }}</th></tr>
              </tfoot>
            </table>

            {{-- matched --}}
            @if ($detail['matched'])
              <div class="callout callout-success">
                Matched to <a href="{{ $detail['matched']['url'] }}" class="font-weight-bold">{{ $detail['matched']['type_label'] }} {{ $detail['matched']['number'] }}</a>
                on {{ date('d/m/Y H:i', strtotime($d->matched_at)) }}.
                @if ($d->match_differences !== [])<div class="small">Differences accepted: @foreach ($d->match_differences as $diff){{ $diff['label'] }} {{ $diff['received'] }} vs {{ $diff['ours'] }}@if (! $loop->last), @endif @endforeach</div>@endif
                @if ($canManage)
                  <form method="post" action="{{ url('/einvoicereceivedunmatch') }}" class="mt-2">@csrf
                    <input type="hidden" name="id" value="{{ $d->id }}">
                    <button type="submit" class="btn btn-sm btn-outline-danger" id="ejrUnmatch"><i class="fas fa-unlink"></i> Unmatch</button>
                    @if ($detail['matched']['posted'])<span class="ejr-muted ml-2">{{ $detail['matched']['number'] }} is posted for e-invoicing: the match can no longer be undone.</span>@endif
                  </form>
                @endif
              </div>
            @endif

            {{-- differences to accept --}}
            @if ($detail['confirm'] && $canManage)
              <div class="callout callout-warning" id="ejrConfirm">
                <h6>The received e-invoice and {{ $detail['confirm']['ours']['number'] }} differ</h6>
                <table class="table table-sm mb-2">
                  <thead><tr><th></th><th class="text-right">Received</th><th class="text-right">Ours</th><th class="text-right">Difference</th></tr></thead>
                  <tbody>
                    @foreach ($detail['confirm']['differences'] as $diff)
                      <tr><td>{{ $diff['label'] }}</td>
                        <td class="text-right">{{ $diff['field'] === 'date' ? $UI::date($diff['received']) : (is_numeric($diff['received']) ? $money($diff['received']) : $diff['received']) }}</td>
                        <td class="text-right">{{ $diff['field'] === 'date' ? $UI::date($diff['ours']) : (is_numeric($diff['ours']) ? $money($diff['ours']) : $diff['ours']) }}</td>
                        <td class="text-right">{{ $diff['difference'] === null ? '' : ($diff['field'] === 'date' ? $diff['difference'].' days' : $money($diff['difference'])) }}</td></tr>
                    @endforeach
                  </tbody>
                </table>
                <form method="post" action="{{ url('/einvoicereceivedmatch') }}">@csrf
                  <input type="hidden" name="id" value="{{ $d->id }}">
                  <input type="hidden" name="doc" value="{{ $detail['confirm']['ours']['type'] }}:{{ $detail['confirm']['ours']['id'] }}">
                  <input type="hidden" name="confirm" value="1">
                  <label style="font-weight:normal" class="mr-3"><input type="checkbox" name="accept" value="1" required> I accept these differences</label>
                  <button type="submit" class="btn btn-warning" id="ejrConfirmMatch"><i class="fas fa-link"></i> Match anyway</button>
                  <a href="{{ $link(['show' => $d->id, 'confirm' => null]) }}" class="btn btn-default">Cancel</a>
                </form>
              </div>
            @endif

            {{-- for review: match / create / supplier / ignore --}}
            @if ($d->status === 'new' && $canManage)
              <h6 class="mt-3">Match to one of yours</h6>
              @if ($detail['candidates'] === [])
                <p class="text-muted">No {{ $M::isSales($d->doc_kind) ? 'sales document' : 'bill, expense or return' }} looks like this one. Create it from the e-invoice below.</p>
              @else
                <table class="table table-sm table-hover" id="ejrCandidates">
                  <thead><tr><th>Document</th><th>Date</th><th>Party</th><th>Ref</th><th class="text-right">Total</th><th>Score</th><th>Why</th><th></th></tr></thead>
                  <tbody>
                    @foreach ($detail['candidates'] as $c)
                      <tr>
                        <td><a href="{{ \App\Support\EInvoiceUi::viewUrl($c['type'], $c['id']) }}" target="_blank">{{ $c['type_label'] }} {{ $c['number'] }}</a>
                          @if ($c['posted'])<span class="badge badge-success">Posted</span>@endif</td>
                        <td>{{ $UI::date($c['date']) }}</td>
                        <td>{{ $c['party_name'] }}</td>
                        <td>{{ $c['ref'] }}</td>
                        <td class="text-right">{{ $money($c['total']) }} {{ $c['currency'] }}</td>
                        <td><span class="badge ejr-pill {{ $UI::scoreColor($c['score'])[1] }}">{{ $c['score'] }}%</span></td>
                        <td class="ejr-wrap small">{{ implode(' • ', $c['reasons']) }}
                          @if ($c['differences'] !== [])<div class="text-warning">Differs: {{ implode(', ', array_column($c['differences'], 'label')) }}</div>@endif</td>
                        <td><form method="post" action="{{ url('/einvoicereceivedmatch') }}">@csrf
                          <input type="hidden" name="id" value="{{ $d->id }}"><input type="hidden" name="doc" value="{{ $c['type'] }}:{{ $c['id'] }}">
                          <button type="submit" class="btn btn-sm btn-success ejr-match"><i class="fas fa-link"></i> Match</button></form></td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              @endif

              <div class="row mt-2">
                <div class="col-md-4">
                  <h6>Create from the e-invoice</h6>
                  @if ($d->party_id === null && ! empty($detail['prefill']['new_party']))
                    <p class="small mb-1">The {{ $word }} is not in your parties yet.</p>
                    <button type="button" class="btn btn-sm btn-outline-primary mb-2" id="ejrCreateParty" data-party='@json($detail['prefill']['new_party'])'><i class="fas fa-user-plus"></i> Create {{ $word }}</button>
                  @endif
                  @foreach ($detail['create'] as $option)
                    <a href="{{ $option['url'] }}" class="btn btn-sm btn-primary mb-1 ejr-create" data-type="{{ $option['type'] }}"><i class="fas fa-plus"></i> {{ $option['label'] }}</a>
                  @endforeach
                </div>
                <div class="col-md-4">
                  <h6>Set {{ $word }}</h6>
                  <form method="post" action="{{ url('/einvoicereceivedparty') }}" class="form-inline">@csrf
                    <input type="hidden" name="id" value="{{ $d->id }}">
                    <select name="party" class="form-control form-control-sm mr-1" style="max-width:220px" required>
                      <option value="">Choose…</option>
                      @foreach ($allParties as $pid => $pname)<option value="{{ $pid }}" @selected((int) $d->party_id === (int) $pid)>{{ $pname }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-sm btn-default">Save</button>
                  </form>
                </div>
                <div class="col-md-4">
                  <h6>Ignore</h6>
                  <form method="post" action="{{ url('/einvoicereceivedignore') }}">@csrf
                    <input type="hidden" name="id" value="{{ $d->id }}">
                    <select name="reason" class="form-control form-control-sm mb-1" required>
                      @foreach ($M::IGNORE_REASONS as $key => $label)<option value="{{ $label }}">{{ $label }}</option>@endforeach
                    </select>
                    <input name="note" class="form-control form-control-sm mb-1" maxlength="200" placeholder="Note (optional)">
                    <button type="submit" class="btn btn-sm btn-outline-secondary" id="ejrIgnore"><i class="fas fa-eye-slash"></i> Ignore</button>
                  </form>
                </div>
              </div>
            @endif

            @if ($d->status === 'ignored' && $canManage)
              <form method="post" action="{{ url('/einvoicereceivedrestore') }}" class="mt-2">@csrf
                <input type="hidden" name="id" value="{{ $d->id }}">
                <button type="submit" class="btn btn-sm btn-primary" id="ejrRestore"><i class="fas fa-undo"></i> Restore to For review</button>
              </form>
            @endif

            <h6 class="mt-3">History</h6>
            <ul class="small mb-0" id="ejrHistory">
              @forelse ($detail['events'] as $event)
                <li>{{ date('d/m/Y H:i', strtotime($event->created_at)) }} — {{ $event->text }}@if ($event->username) ({{ $event->username }})@endif
                  @if ($event->error)<span class="text-danger"> {{ $event->error }}</span>@endif</li>
              @empty
                <li class="text-muted">Nothing yet.</li>
              @endforelse
            </ul>
          </div>
          <div class="modal-footer">
            @if ($d->xml_path)<a href="{{ url('/einvoicereceivedxml').'?id='.$d->id }}" class="btn btn-default" id="ejrXml"><i class="fas fa-file-code"></i> Download XML</a>@endif
            <a href="{{ $back }}" class="btn btn-secondary">Close</a>
          </div>
        </div>
      </div>
    </div>
  @endif
@endsection

@push('scripts')
<script>
$(function () {
  $('[data-toggle="tooltip"]').tooltip && $('[data-toggle="tooltip"]').tooltip();
  var detail = $('#ejrDetail');
  if (detail.length) {
    detail.modal({ backdrop: 'static', show: true });
    detail.on('hidden.bs.modal', function () { if (!window.ejrToParty) { window.location = detail.data('back'); } });
  }
  // "Create supplier": the Add Party modal, filled from the e-invoice; after saving, the page recognises it by its TRN
  $('#ejrCreateParty').on('click', function () {
    var p = $(this).data('party') || {};
    window.ejrToParty = true;
    detail.modal('hide');
    var set = function (sel, v) { var el = $(sel); if (el.length && v !== undefined && v !== null && v !== '') { el.val(v).trigger('change'); } };
    set('#partynameaddparty', p.party_name); set('#typeaddparty', p.type); set('#trnaddparty', p.trn);
    set('#addressaddparty', p.address); set('#countryaddparty', p.country); set('#emirateaddparty', p.emirate); set('#cityaddparty', p.city);
    if (p.vat_registered) { $('#vatregisteredaddparty').prop('checked', true).trigger('change'); }
    $('#addpartymodal').modal('show');
  });
});
</script>
@endpush
