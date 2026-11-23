{{-- FTA plan F12: the VAT 201 return (Pages\VatreturnController; the panel's VAT Return page shows the same table). --}}
@extends('layouts.app')

@section('content')
  @php($accuracy = (int) cfg('amount_accuracy'))
  @php($money = fn (float $v): string => number_format($v, $accuracy))
  @php($query = 'year='.$year.'&period='.$period)
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <h1>VAT Return (VAT 201)</h1>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <form method="get" action="{{ url('/vatreturn') }}" class="form-inline mb-2">
            <label class="mr-2">Year</label>
            <select name="year" class="form-control mr-3" onchange="this.form.period.selectedIndex = 0; this.form.submit()">
              @foreach (range((int) date('Y') + 1, (int) date('Y') - 6) as $y)
                <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
              @endforeach
            </select>
            <label class="mr-2">Tax period</label>
            <select name="period" class="form-control mr-3" onchange="this.form.submit()">
              @foreach ($periods as $i => [$label, $pfrom, $pto])
                <option value="{{ $i }}" @selected($i === $period)>{{ $label }} ({{ date('d/m/Y', strtotime($pfrom)) }} – {{ date('d/m/Y', strtotime($pto)) }})</option>
              @endforeach
            </select>
            @if ($filed)
              <span class="badge badge-success p-2">Filed {{ date('d/m/Y', strtotime($saved->filed_on)) }} · {{ $saved->fta_reference }}</span>
            @elseif ($saved && $saved->status === 'reopened')
              <span class="badge badge-danger p-2">Reopened — not filed</span>
            @elseif ($saved)
              <span class="badge badge-warning p-2">Draft</span>
            @else
              <span class="badge badge-secondary p-2">Not saved</span>
            @endif
          </form>
          <small class="text-muted">The tax periods follow the VAT Report's setting. Click a box number to see the documents behind it.</small>

          {{-- FTA plan F13: the VAT return file (a draft's file is marked DRAFT) --}}
          <div class="mt-2">
            <a href="{{ url('/vatreturnfile?'.$query.'&format=xlsx') }}" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> VAT return file (.xlsx)</a>
            <a href="{{ url('/vatreturnfile?'.$query.'&format=xml') }}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file-code"></i> VAT return file (.xml)</a>
          </div>

          @foreach ($return['warnings'] as $warning)
            <div class="alert alert-warning mt-2 mb-0">{{ $warning }}</div>
          @endforeach

          <form method="post" action="{{ url('/vatreturn') }}" class="mt-3">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="period" value="{{ $period }}">

            @include('partials.vat-return-table', [
              'return' => $return,
              'editable' => ! $filed,
              'input' => fn (string $name, float $value): string => 'name="manual['.str_replace('.', '][', $name).']" value="'.e(number_format($value, 2, '.', '')).'" class="form-control form-control-sm d-inline-block"',
              'open' => fn (string $box): string => 'href="'.e(url('/vatreturn?'.$query.'&box='.$box)).'"',
              'money' => $money,
            ])

            @unless ($filed)
              <div class="mt-3">
                <button type="submit" name="savedraft" value="1" class="btn btn-primary">Save draft</button>
                @if (\App\Support\Legacy::role() === 1)
                  <span class="ml-4">
                    Filed on <input type="date" name="filed_on" value="{{ date('Y-m-d') }}" class="form-control form-control-sm d-inline-block" style="width:auto">
                    FTA reference <input name="fta_reference" maxlength="50" class="form-control form-control-sm d-inline-block" style="width:12em">
                    <button type="submit" name="markfiled" value="1" class="btn btn-warning"
                            onclick="return confirm('The boxes are frozen and the period counts as filed: its documents can no longer be changed. Mark as filed?')">Mark as filed</button>
                  </span>
                @endif
              </div>
            @endunless
          </form>

          {{-- FTA plan R1.7: reopen a filed return (administrators: their password and a reason) --}}
          @if ($filed && \App\Support\Legacy::role() === 1)
            <div class="mt-3">
              <button type="button" class="btn btn-outline-danger btn-sm" data-toggle="collapse" data-target="#ej-vat-reopen"><i class="fas fa-lock-open"></i> Reopen this return</button>
              <div id="ej-vat-reopen" class="collapse mt-2">
                <div class="alert alert-warning">{{ \App\Services\VatReturnService::REOPEN_WARNING }}</div>
                <form method="post" action="{{ url('/vatreturn') }}" class="form-inline" onsubmit="return confirm('Reopen the filed VAT return? Its filing is kept in the history and the period is unlocked.')">
                  @csrf
                  <input type="hidden" name="year" value="{{ $year }}">
                  <input type="hidden" name="period" value="{{ $period }}">
                  <input type="password" name="reopen_password" class="form-control form-control-sm mr-2" placeholder="Your password" autocomplete="current-password" required>
                  <input name="reopen_reason" maxlength="255" class="form-control form-control-sm mr-2" style="width:24em" placeholder="Reason for reopening" required>
                  <button type="submit" name="reopen" value="1" class="btn btn-danger btn-sm">Reopen</button>
                </form>
              </div>
            </div>
          @endif
        </div>
      </div>

      @if ($history)
        <div class="card">
          <div class="card-header"><h3 class="card-title">Earlier filings of this return</h3></div>
          <div class="card-body">
            @include('partials.vat-return-history', ['history' => $history, 'money' => $money])
          </div>
        </div>
      @endif

      @if ($box)
        <div class="card">
          <div class="card-header"><h3 class="card-title">Box {{ $box }} — {{ \App\Services\VatReturnService::BOXES[$box][0] }}</h3></div>
          <div class="card-body">
            @include('partials.vat-return-lines', ['lines' => $return['lines'][$box] ?? [], 'money' => $money])
          </div>
        </div>
      @endif
    </section>
  </div>
@endsection
