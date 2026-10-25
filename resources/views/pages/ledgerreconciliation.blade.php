{{-- Port-era feature, no legacy file — Gold Ledger > Ledger Reconciliation, admin only (App\Services\GoldLedger\Reports\LedgerReconciliationService) --}}
@extends('layouts.app')

@section('content')
  @include('pages.partials.gold-ledger-styles')

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Ledger Reconciliation
            <small class="d-block text-muted" style="font-weight:400">The state of the gold ledger, the exceptions to work through before go-live, and what <code>ej:ledger-verify</code> says.</small>
          </h3>
          <div class="card-tools no-print">
            <a href="{{ url('/ledgerreconciliation?verify=1'.($kind !== '' ? '&kind='.urlencode($kind) : '')) }}" class="btn btn-warning" id="glverify"
               title="Replays the plan of every document against the ledger: it can take a while on a large database"><i class="fas fa-check-double"></i> Run verification</a>
            <button type="button" class="btn btn-primary" onclick="window.print();"><i class="fas fa-print"></i> Print</button>
          </div>
        </div>
        <div class="card-body">

        <div class="row">
          <div class="col-lg-4 mb-3">
            <div class="card card-outline {{ $live ? 'card-success' : 'card-warning' }} gl-block">
              <div class="card-header">Status</div>
              <div class="card-body">
                @if ($live)
                  <span class="badge badge-success" style="font-size:1rem">Live</span>
                  <p class="gl-note mt-2 mb-0">Refusals are enforced: a priced disposal short of priced grams, or an edit taking back grams a later document used, is refused in both UIs.</p>
                @else
                  <span class="badge badge-warning" style="font-size:1rem">Soft mode</span>
                  <p class="gl-note mt-2 mb-0">Not live yet: what would be refused is recorded as an exception instead. Go live with <code>php artisan ej:ledger-golive</code> once the exceptions are cleared and verification is consistent.</p>
                @endif
              </div>
            </div>
          </div>

          <div class="col-lg-8 mb-3">
            <h5>Last runs</h5>
            <table class="table table-bordered table-sm gl-table" width="100%">
              <thead class="gl-head">
                <tr>
                  <th>#</th>
                  <th>Run</th>
                  <th>Status</th>
                  <th>Started</th>
                  <th>Finished</th>
                  <th class="num">Documents</th>
                  <th class="num">Issues recorded</th>
                  <th>By</th>
                  <th>Note</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($runs as $run)
                  <tr>
                    <td>{{ $run->id }}</td>
                    <td>{{ $runKinds[(int) $run->kind] ?? $run->kind }}</td>
                    <td>
                      @php($status = (int) $run->status)
                      <span class="badge {{ $status === \App\Support\GoldLedger\Ledger::RUN_DONE ? 'badge-success' : ($status === \App\Support\GoldLedger\Ledger::RUN_FAILED ? 'badge-danger' : 'badge-info') }}">{{ $runStatuses[$status] ?? $status }}</span>
                    </td>
                    <td>{{ $run->started_at ? date('d/M/Y H:i', strtotime($run->started_at)) : '' }}</td>
                    <td>{{ $run->finished_at ? date('d/M/Y H:i', strtotime($run->finished_at)) : '' }}</td>
                    <td class="num">{{ number_format((int) $run->documents) }}</td>
                    <td class="num">{{ number_format((int) $run->exceptions) }}</td>
                    <td>{{ $users[$run->user_id] ?? '' }}</td>
                    <td>{{ $run->note }}</td>
                  </tr>
                @empty
                  <tr><td colspan="9" class="text-center text-muted">No rebuild or go-live has run yet (<code>php artisan ej:ledger-rebuild</code>).</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>

        @if ($verify !== null)
          <h5 id="glverification">Verification
            @if ($consistent)
              <span class="badge badge-success">consistent</span>
            @else
              <span class="badge badge-danger">not consistent</span>
            @endif
          </h5>

          <div class="row">
            <div class="col-lg-4 mb-3">
              <h6>Stale documents <span class="badge badge-{{ count($verify['stale']) ? 'danger' : 'success' }}">{{ count($verify['stale']) }}</span></h6>
              <p class="gl-note">The ledger no longer describes them as they are now (a writer without its hook, a failed sync). <code>ej:ledger-verify --repair</code> reposts them.</p>
              <table class="table table-bordered table-sm gl-table" width="100%">
                <tbody>
                  @forelse ($verify['stale'] as $doc)
                    @php($url = $docurl($doc['type'], (int) $doc['id']))
                    <tr><td>@if ($url)<a href="{{ $url }}" target="_blank">{{ $doc['reference'] }}</a>@else{{ $doc['reference'] }}@endif</td></tr>
                  @empty
                    <tr><td class="text-muted">None</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>

            <div class="col-lg-4 mb-3">
              <h6>Broken layers <span class="badge badge-{{ count($verify['layers']) ? 'danger' : 'success' }}">{{ count($verify['layers']) }}</span></h6>
              <p class="gl-note">Layers whose grams in &ne; grams allocated + grams left.</p>
              <table class="table table-bordered table-sm gl-table" width="100%">
                <thead class="gl-head"><tr><th>Layer</th><th class="num">Grams in</th><th class="num">Allocated</th><th class="num">Left</th></tr></thead>
                <tbody>
                  @forelse ($verify['layers'] as $layer)
                    <tr>
                      <td>#{{ $layer['layer_id'] }}</td>
                      <td class="num">{{ $fw($layer['qty']) }}</td>
                      <td class="num">{{ $fw($layer['used']) }}</td>
                      <td class="num">{{ $fw($layer['remaining']) }}</td>
                    </tr>
                  @empty
                    <tr><td colspan="4" class="text-muted">None</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>

            <div class="col-lg-4 mb-3">
              <h6>Barcodes without making <span class="badge badge-{{ count($pieces) ? 'danger' : 'success' }}">{{ count($pieces) }}</span></h6>
              <p class="gl-note">Pieces in stock with no making layer left (the first 500).</p>
              <table class="table table-bordered table-sm gl-table" width="100%">
                <thead class="gl-head"><tr><th>Barcode</th><th>Item</th></tr></thead>
                <tbody>
                  @forelse ($pieces as $piece)
                    <tr><td><a href="{{ url('/barcodehistory?barcode='.urlencode($piece['barcode'])) }}" target="_blank">{{ $piece['barcode'] }}</a></td><td>{{ $piece['item_code'] }}</td></tr>
                  @empty
                    <tr><td colspan="2" class="text-muted">None</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>

          <h6>Metal reconciliation (pure g)</h6>
          <table class="table table-bordered table-sm gl-table" id="glmetals" width="100%">
            <thead class="gl-head">
              <tr>
                <th>Metal</th>
                <th class="num">Physical stock</th>
                <th class="num">Priced left</th>
                <th class="num">Sold uncovered</th>
                <th class="num">Net Unfix obligations</th>
                <th class="num">Exchanges</th>
                <th class="num">Revaluations</th>
                <th class="num">Expected</th>
                <th class="num">Unexplained</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($verify['metals'] as $row)
                <tr>
                  <td>{{ $row['metal'] }}</td>
                  <td class="num">{{ $fw($row['physical']) }}</td>
                  <td class="num">{{ $fw($row['priced']) }}</td>
                  <td class="num">{{ $fw($row['uncovered']) }}</td>
                  <td class="num">{{ $fw($row['obligations']) }}</td>
                  <td class="num">{{ $fw($row['exchanges']) }}</td>
                  <td class="num">{{ $fw($row['revaluations']) }}</td>
                  <td class="num">{{ $fw($row['expected']) }}</td>
                  <td class="num {{ $row['unexplained']->abs()->isGreaterThan('0.0005') ? 'text-danger font-weight-bold' : '' }}">{{ $fw($row['unexplained']) }}</td>
                </tr>
              @empty
                <tr><td colspan="9" class="text-muted">No metal in stock or in the ledger.</td></tr>
              @endforelse
            </tbody>
          </table>
          <p class="gl-note">
            Expected = priced grams left &minus; priced grams sold uncovered &minus; net Unfix obligations + the weight the exchanges and the revaluations added.
            The rest is unexplained: hedge positions (<code>tbl_position</code>) and the Classic metal-voucher edit drift are known causes (README "Gold ledger", Known limitations).
          </p>
          <br>
        @endif

        <h5>Ledger exceptions <span class="badge badge-secondary">{{ $total }}</span></h5>
        <div class="row mb-2">
          @foreach ($counts as $key => $c)
            <div class="col-lg-3 col-md-4 col-6 mb-2">
              <a href="{{ url('/ledgerreconciliation?kind='.urlencode($key)) }}" class="d-block border rounded px-2 py-1 {{ $kind === $key ? 'border-primary bg-light' : '' }}">
                <span class="badge {{ $c['count'] ? 'badge-danger' : 'badge-light' }}">{{ $c['count'] }}</span> {{ $c['label'] }}
              </a>
            </div>
          @endforeach
        </div>

        <form method="get" action="{{ url('/ledgerreconciliation') }}" class="no-print mb-3" id="glkindfilter">
          <div class="row">
            <div class="col-md-4">
              <select class="form-control" name="kind" id="glkind" onchange="this.form.submit()">
                <option value="">All kinds</option>
                @foreach ($counts as $key => $c)
                  <option value="{{ $key }}" @selected($kind === $key)>{{ $c['label'] }} ({{ $c['count'] }})</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-1">
              <button type="submit" class="btn btn-warning" style="width:100%">Filter</button>
            </div>
            <div class="col-md-1">
              <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
            </div>
          </div>
        </form>

        <table class="table table-bordered table-sm gl-table" id="gltable" width="100%">
          <thead class="gl-head">
            <tr>
              <th>#</th>
              <th>Kind</th>
              <th>Document</th>
              <th>Message</th>
              <th>Recorded</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($exceptions as $e)
              <tr>
                <td>{{ $e['id'] }}</td>
                <td>{{ $e['kind_label'] }}</td>
                <td>@if ($e['url'])<a href="{{ $e['url'] }}" target="_blank">{{ $e['reference'] }}</a>@else{{ $e['reference'] }}@endif</td>
                <td>{{ $e['message'] }}</td>
                <td data-sort="{{ $e['created_at'] }}">{{ $e['created_at'] !== '' ? date('d/M/Y H:i', strtotime($e['created_at'])) : '' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <p class="gl-note">The latest 1,000 exceptions{{ $kind !== '' ? ' of this kind' : '' }}. Correct the data, then rebuild (<code>php artisan ej:ledger-rebuild</code>).</p>

        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $('#gltable').DataTable({
    "scrollX": true,
    dom: 'Bfrtip',
    paging: false,
    order: [[0, 'desc']],
    buttons: [
      { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: 'Ledger exceptions' },
      { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: 'Ledger exceptions' },
      { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: 'Ledger exceptions' }
    ]
  });
});
</script>
@endpush
