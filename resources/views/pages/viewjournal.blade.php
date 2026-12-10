{{-- Port of viewjournal.php — PORT-ERA ADDITION: the whole multi-line journal entry (JournalEntryService::load()), in the look of the old viewjournal / viewbill; keep on re-port --}}
@extends('layouts.app')

@php
    $fmt = fn ($n) => number_format((float) $n, (int) $amount_accuracy);
    $dt = fn ($v) => $v ? date('d/m/Y h:i A', strtotime((string) $v) ?: 0) : '';
    $rate = fn ($v) => rtrim(rtrim(number_format((float) $v, (int) $exchange_rate_accuracy), '0'), '.');
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
          <div class="col-sm-6 text-right">
            @if ($entry && \App\Support\LegacyAccess::can('journal.print'))
            <a class="btn btn-success" href="{{ url('/journalprint?id='.(int) $entry['entry_no']) }}" target="_blank"><i class="fas fa-print"></i> Print</a>
            @endif
            @if ($role == 1 && $entry)
            <a class="btn btn-info" href="{{ url('/journalaudit') }}?journal={{ (int) $entry['entry_no'] }}"><i class="fas fa-history"></i> Audit Log</a>
            @endif
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      @if (! $entry)
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Journal</h3>
        </div>
        <div class="card-body">
          <p><b>Journal not found</b></p>
          <p>Journal #{{ (int) $id }} does not exist or was deleted.</p>
        </div>
        <div class="card-footer">
          <a class="btn btn-danger btn-flat" style="float:left" href="{{ url('/viewjournals') }}">Back</a>
        </div>
      </div>
      @else
      @php($foreign = (int) $entry['currency'] !== 1)
      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <div class="row">
            <div class="col-md-6">
              <h3 class="card-title">View Journal</h3>
            </div>
            <div class="col-md-6">
              <h3 class="card-title" style="float:right"><b>{{ $entry['branch_name'] }}</b></h3>
            </div>
          </div>
        </div>

        <div class="card-body">

        <div class="row">

          <div class="{{ $foreign ? 'col-md-3' : 'col-md-4' }}">
            <label>Journal #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
              <input type="text" class="form-control" id="journalnumber" value="{{ $entry['entry_no'] }}" autocomplete="off" readonly>
              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
              </div>
            </div>
          </div>

          <div class="{{ $foreign ? 'col-md-3' : 'col-md-4' }}">
            <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
              <input type="text" class="form-control" id="date" value="{{ date('d/m/Y', strtotime($entry['date']) ?: 0) }}" autocomplete="off" readonly>
              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
              </div>
            </div>
          </div>

          <div class="{{ $foreign ? 'col-md-3' : 'col-md-4' }}">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
              <input type="text" class="form-control" id="currencyabb" value="{{ $entry['currency_abb'] }}" autocomplete="off" readonly>
              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
              </div>
            </div>
          </div>

          @if ($foreign)
          <div class="col-md-3">
            <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <div class="input-group">
              <input type="text" class="form-control" id="exchangerate" value="{{ $rate($entry['exchangerate']) }}" autocomplete="off" readonly>
              <div class="input-group-append">
                <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
              </div>
            </div>
          </div>
          @endif

        </div>

        <br>

        <div class="row">
          <div class="col-md-12">
            <div class="input-group mb-3">
              <div class="input-group-prepend">
                <span class="input-group-text"><b>Memo</b></span>
              </div>
              <input type="text" class="form-control memo" id="memo" value="{{ $entry['memo'] }}" aria-label="Memo" autocomplete="off" readonly>
            </div>
          </div>
        </div>

        <br>

        <div class="table-responsive">
        <table class="table table-bordered" id="gj-view-lines">
          <thead>
            <tr>
              <th width="60%">Account / Party</th>
              <th width="20%">Debit</th>
              <th width="20%">Credit</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($entry['lines'] as $line)
              <tr>
                <td>
                  <a href="{{ url(($line['is_party'] ? '/partystatement' : '/accountstatement').'?id='.$line['id']) }}" title="Open the {{ $line['is_party'] ? 'party' : 'account' }} statement">{{ $line['label'] }}</a>
                </td>
                <td class="text-right">{!! $line['debit'] > 0 ? e($fmt($line['debit'])).' <b>'.e($entry['currency_abb']).'</b>' : '' !!}</td>
                <td class="text-right">{!! $line['credit'] > 0 ? e($fmt($line['credit'])).' <b>'.e($entry['currency_abb']).'</b>' : '' !!}</td>
              </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr>
              <th class="text-right">Total <span class="badge badge-success">Balanced</span></th>
              <th class="text-right" data-total="debit">{{ $fmt($entry['total_debit']) }} <b>{{ $entry['currency_abb'] }}</b></th>
              <th class="text-right" data-total="credit">{{ $fmt($entry['total_credit']) }} <b>{{ $entry['currency_abb'] }}</b></th>
            </tr>
          </tfoot>
        </table>
        </div>

        @if ($foreign)
          <p><b>Home-currency total: {{ $fmt($entry['base_total']) }} {{ $baseCurrency }}</b> ({{ $fmt($entry['total']) }} {{ $entry['currency_abb'] }} × {{ $rate($entry['exchangerate']) }})</p>
        @endif

        <p class="text-muted small mb-0">
          Creator: <b>{{ $entry['creator_name'] ?: '-' }}</b> {{ $dt($entry['created_at']) }}
          @if ($entry['editor_name'] !== '')
            &nbsp; Editor: <b>{{ $entry['editor_name'] }}</b> {{ $dt($entry['edited_at']) }}
          @endif
        </p>

        </div>
        <!-- /.card-body -->

        <div class="card-footer">
          <button class="btn btn-danger btn-flat" style="float:left" onclick="window.history.go(-1); return false;">Back</button>
          @if ($entry['purchase_fixing_id'])
            {{-- the premium of a Fixing & Premium voucher: changed only with the voucher --}}
            <a href="{{ \App\Support\PurchaseFixingPremium::voucherUrl($entry['purchase_fixing_id']) }}" class="badge badge-secondary" style="float:right;white-space:normal" title="{{ \App\Support\PurchaseFixingPremium::lockMessage($entry['purchase_fixing_id']) }}"><i class="fas fa-lock"></i> {{ \App\Support\PurchaseFixingPremium::lockBadge($entry['purchase_fixing_id']) }}</a>
          @elseif ($entry['locked_year'])
            {{-- the Corporate Tax provision: changed only from the Corporate Tax page --}}
            <a href="{{ \App\Services\CorporateTaxService::lockUrl($entry['locked_year']) }}" class="badge badge-secondary" style="float:right;white-space:normal" title="{{ \App\Services\CorporateTaxService::lockMessage($entry['locked_year']) }}"><i class="fas fa-lock"></i> {{ \App\Services\CorporateTaxService::lockBadge($entry['locked_year']) }}</a>
          @else
            <a href="{{ url('/editjournal?id='.$entry['entry_no']) }}" class="btn btn-warning btn-flat btneditviewjournal" style="float:right">Edit</a>
            <button type="button" id="{{ $entry['entry_no'] }}" class="btn btn-danger btn-flat btndeleteviewjournal" style="float:right;margin-right:2px" data-summary="Journal #{{ $entry['entry_no'] }} · {{ date('d/m/Y', strtotime($entry['date']) ?: 0) }} · {{ $fmt($entry['total']) }} {{ $entry['currency_abb'] }} · {{ count($entry['lines']) }} lines">Delete</button>
          @endif
        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->
      @endif

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $('.btndeleteviewjournal').on('click', function () {
    var pid = $(this).attr('id');
    swal({
      title: 'Delete this journal entry?',
      text: $(this).data('summary') + "\n\nEvery line of the entry is removed from the ledgers and reports. The deletion is recorded in the audit log.",
      icon: 'warning',
      buttons: ['Cancel', 'Delete journal'],
      dangerMode: true,
    }).then(function (willDelete) {
      if (!willDelete) { return; }
      $.ajax({
        url: '{{ url('/ajax/ajaxdelete') }}',
        type: 'post',
        data: { id: pid, type: 37 },
        success: function () { window.location.href = '{{ url('/viewjournals') }}'; }
        // a refusal (CT lock, edit lock, closed period) answers 409 / 423: partials/edit-guard and partials/closing-date show it
      });
    });
  });
});
</script>
@endpush
