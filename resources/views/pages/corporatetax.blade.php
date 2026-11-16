{{-- UAE Corporate Tax (Pages\CorporatetaxController; the panel's Corporate Tax page shows the same computation). --}}
@extends('layouts.app')

@section('content')
  @php($accuracy = (int) cfg('amount_accuracy'))
  @php($money = fn (float $v): string => number_format($v, $accuracy))
  @php($isAdmin = \App\Support\Legacy::role() === 1)
  @php($currentYear = app(\App\Services\CorporateTaxService::class)->currentYear())
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <h1>Corporate Tax</h1>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <form method="get" action="{{ url('/corporatetax') }}" class="form-inline mb-2">
            <label class="mr-2">Tax year</label>
            <select name="year" class="form-control mr-3" onchange="this.form.submit()">
              @foreach (range(max($currentYear + 1, $year), min(2023, $year)) as $y)
                <option value="{{ $y }}" @selected($y === $year)>FY {{ $y }}</option>
              @endforeach
            </select>
            @if ($saved && $saved->posted_at)
              <span class="badge badge-success p-2">Provision posted</span>
            @elseif ($saved)
              <span class="badge badge-warning p-2">Draft</span>
            @else
              <span class="badge badge-secondary p-2">Not saved</span>
            @endif
            <a href="{{ url('/corporatetaxprint?year='.$year) }}" target="_blank" class="btn btn-sm btn-outline-secondary ml-auto"><i class="fas fa-print"></i> Print</a>
          </form>
          <small class="text-muted">The tax year is named after the year it ends in and starts in the month set in Settings &gt; General. Every branch is included.</small>

          <form method="post" action="{{ url('/corporatetax') }}" class="mt-3" id="ctform">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">

            @include('partials.corporate-tax', [
              'ct' => $ct,
              'saved' => $saved,
              'money' => $money,
              'sbrInput' => fn (): string => 'name="sbr_elected" value="1"',
            ])

            {{-- the hand-entered adjustments --}}
            <div class="row mt-3">
              @foreach (['addbacks' => 'Add-backs (non-deductible expenses)', 'deductions' => 'Deductions (exempt income, reliefs)'] as $kind => $title)
                <div class="col-md-6">
                  <h6 class="mb-2">{{ $title }}</h6>
                  <table class="table table-sm mb-1" data-ct-lines="{{ $kind }}">
                    <thead><tr><th>Description</th><th style="width:10em" class="text-right">Amount</th><th style="width:2.5em"></th></tr></thead>
                    <tbody>
                      @foreach ([...$ct[$kind], ['description' => '', 'amount' => 0]] as $i => $line)
                        <tr>
                          <td><input name="{{ $kind }}[{{ $i }}][description]" value="{{ $line['description'] }}" maxlength="200" class="form-control form-control-sm"></td>
                          <td><input name="{{ $kind }}[{{ $i }}][amount]" value="{{ $line['amount'] != 0 ? number_format($line['amount'], 2, '.', '') : '' }}" type="number" step="0.01" class="form-control form-control-sm text-right"></td>
                          <td><button type="button" class="btn btn-sm btn-link text-danger p-0 ct-remove" title="Remove line"><i class="fas fa-times"></i></button></td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                  <button type="button" class="btn btn-sm btn-outline-secondary ct-add" data-kind="{{ $kind }}"><i class="fas fa-plus"></i> Add line</button>
                </div>
              @endforeach
            </div>

            <div class="form-inline mt-3">
              <label class="mr-2">Tax losses brought forward</label>
              <input name="losses_bf" type="number" step="0.01" min="0" value="{{ number_format($ct['losses_bf'], 2, '.', '') }}" class="form-control form-control-sm text-right" style="width:12em">
              <small class="text-muted ml-2">Relief is capped at 75% of the taxable income before losses.</small>
            </div>

            <div class="mt-3">
              <button type="submit" class="btn btn-primary">Save draft</button>
              @if ($isAdmin)
                <button type="submit" formaction="{{ url('/corporatetaxpost') }}" class="btn btn-warning ml-2"
                        onclick="return confirm('Post the Corporate Tax provision of FY {{ $year }} ({{ $money($ct['ct_due']) }}) as a journal dated {{ date('d/m/Y', strtotime($ct['period_to'])) }}? A posted provision is updated, never doubled.')">Post provision</button>
              @endif
            </div>
          </form>
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
  (function () {
    document.querySelectorAll('.ct-add').forEach(function (button) {
      button.addEventListener('click', function () {
        var body = document.querySelector('[data-ct-lines="' + button.dataset.kind + '"] tbody');
        var row = body.rows[body.rows.length - 1].cloneNode(true);
        var index = Date.now();
        row.querySelectorAll('input').forEach(function (input) {
          input.name = input.name.replace(/\[\d+\]/, '[' + index + ']');
          input.value = '';
        });
        body.appendChild(row);
      });
    });
    document.addEventListener('click', function (e) {
      var button = e.target.closest('.ct-remove');
      if (!button) return;
      var row = button.closest('tr');
      if (row.parentNode.rows.length > 1) {
        row.remove();
      } else {
        row.querySelectorAll('input').forEach(function (input) { input.value = ''; });
      }
    });
  })();
</script>
@endpush
