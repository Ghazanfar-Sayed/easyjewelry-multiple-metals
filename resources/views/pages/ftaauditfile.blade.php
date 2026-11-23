{{-- FTA plan F15: the FTA Audit File (Pages\FtaauditfileController; the panel's VAT Reports > FTA Audit File shows the same). --}}
@extends('layouts.app')

@section('content')
  @php($accuracy = (int) cfg('amount_accuracy'))
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid"><h1>FTA Audit File</h1></div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <p>The FTA Audit File (FAF, version {{ \App\Services\FafExportService::VERSION }}) is the CSV file the FTA asks for during a tax audit:
            company details, every purchase and supply line with its tax code, and the general ledger of the period.</p>

          <form method="get" action="{{ url('/ftaauditfile') }}" class="form-inline mb-3">
            <label class="mr-2">From</label>
            <input type="date" name="fromdate" value="{{ $fromdate }}" class="form-control mr-3">
            <label class="mr-2">To</label>
            <input type="date" name="todate" value="{{ $todate }}" class="form-control mr-3">
            <button type="submit" class="btn btn-secondary mr-2">Check</button>
            @if ($problems === [])
              <a href="{{ url('/ftaauditfile?fromdate='.$fromdate.'&todate='.$todate.'&download=1') }}" class="btn btn-primary">Download FAF (.csv)</a>
            @endif
          </form>

          @include('partials.faf-summary', [
            'data' => $data,
            'problems' => $problems,
            'money' => fn (float $v): string => number_format($v, $accuracy),
          ])
        </div>
      </div>
    </section>
  </div>
@endsection
