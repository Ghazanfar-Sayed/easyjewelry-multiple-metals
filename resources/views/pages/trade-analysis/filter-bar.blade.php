{{-- The filter bar of the TradeAnalysis pages: From / To (left out when $noDates: the stock is what is on hand now),
     then the inputs the page asks for — $measure (By Month: "Compare on"), $suppliers, $types (party types),
     $numbers ([name => [label, placeholder]]), $nationalities, $karats, $choices ([name => [options, selected]],
     a select without an "All" row). The Filter button reloads the page with
     every input that is on it (see script.blade.php).

     Then the metal tabs (partials.metal-tabs: "All metals" | Gold | Silver …, ?metal= kept by the Filter button
     through the hidden input) and a line on what the open tab sums; $headerOnly = a page of whole-document money
     (Expenses, Over 55,000) that belongs to no metal and lists nothing on a metal tab. --}}
@php($extras = isset($measure) || isset($suppliers) || isset($types) || isset($numbers) || isset($nationalities) || isset($choices))
        <div class="daterangefilter">
          <div class="row">
            @if (empty($noDates))
            <div class="{{ $extras ? 'col-md-2' : 'col-md-5' }}">
              <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-primary text-white"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control" id="fromdate" value="{{ request('fromdate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy">
              </div>
            </div>

            <div class="{{ $extras ? 'col-md-2' : 'col-md-5' }}">
              <div class="input-group">
                  <input type="text" class="form-control" id="todate" value="{{ request('todate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy">
                  <div class="input-group-append">
                    <span class="input-group-text bg-primary text-white"><b>To</b></span>
                  </div>
              </div>
            </div>
            @endif

            @isset($measure)
            <div class="col-md-2">
              <select class="form-control" id="measure" data-filter="measure" autocomplete="off" title="Compare on">
                  @foreach (array_diff_key($analysis::measures(), ($allMetals ?? false) ? array_flip(\App\Services\TradeAnalysis::GRAM_FIGURES) : []) as $key => $label)
                      <option value="{{ $key }}" @selected($key === $measure)>Compare on {{ $label }}</option>
                  @endforeach
              </select>
            </div>
            @endisset

            @isset($suppliers)
            <div class="{{ isset($measure) ? 'col-md-2' : 'col-md-3' }}">
              <select class="form-control" id="supplier" data-filter="supplier" autocomplete="off">
                  <option value="">All suppliers</option>
                  @foreach ($suppliers as $id => $name)
                      <option value="{{ $id }}" @selected((string) $id === (string) request('supplier'))>{{ $name }}</option>
                  @endforeach
              </select>
            </div>
            @endisset

            @isset($types)
            <div class="col-md-3">
              <select class="form-control" id="type" data-filter="type" autocomplete="off">
                  <option value="">All {{ strtolower($analysis::ROLE) }} types</option>
                  @foreach ($types as $id => $name)
                      <option value="{{ $id }}" @selected((string) $id === (string) request('type'))>{{ $name }}</option>
                  @endforeach
              </select>
            </div>
            @endisset

            @isset($numbers)
            @foreach ($numbers as $name => [$label, $placeholder])
            <div class="col-md-2">
              <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text"><b>{{ $label }}</b></span>
                  </div>
                  <input type="number" min="0" class="form-control" id="{{ $name }}" data-filter="{{ $name }}" value="{{ request($name) }}" placeholder="{{ $placeholder }}" autocomplete="off">
              </div>
            </div>
            @endforeach
            @endisset

            @isset($nationalities)
            <div class="col-md-3">
              <select class="form-control" id="nationality" data-filter="nationality" autocomplete="off">
                  <option value="">All nationalities</option>
                  @foreach ($nationalities as $nationality)
                      <option value="{{ $nationality }}" @selected($nationality === (string) request('nationality'))>{{ $nationality }}</option>
                  @endforeach
              </select>
            </div>
            @endisset

            @isset($choices)
            @foreach ($choices as $name => [$options, $selected])
            <div class="col-md-2">
              <select class="form-control" id="{{ $name }}" data-filter="{{ $name }}" autocomplete="off">
                  @foreach ($options as $key => $label)
                      <option value="{{ $key }}" @selected((string) $key === (string) $selected)>{{ $label }}</option>
                  @endforeach
              </select>
            </div>
            @endforeach
            @endisset

            @isset($karats)
            <div class="{{ isset($measure) ? 'col-md-2' : 'col-md-3' }}">
              <select class="form-control" id="karat" data-filter="karat" autocomplete="off">
                  <option value="">All karats</option>
                  @foreach ($karats as $karat)
                      <option value="{{ $karat }}" @selected((string) $karat === (string) request('karat'))>{{ $karat }}</option>
                  @endforeach
              </select>
            </div>
            @endisset

            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-warning btn-block text-white font-weight-bold" id="filterbydate"><i class="fas fa-search"></i> Filter</button>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-danger btn-block font-weight-bold" onclick="window.location = window.location.pathname;"><i class="fas fa-redo"></i> Clear</button>
            </div>
          </div>
        </div>

        @isset($metalTabs)
        @if ($metalTabs->show())
        <input type="hidden" id="metal" data-filter="metal" value="{{ $metalTabs->current }}">
        <div class="mt-3">
          @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
        </div>
        <p class="text-muted small mb-0">
          @if ($metalTabs->isAll())
            All metals: money only — the weights of different metals are never added together; open a metal tab for its grams.
          @elseif (! empty($headerOnly))
            <b>These amounts (cheques, whole {{ $analysis::DOCUMENT }} totals) belong to no metal: they are listed on "All metals" only.</b>
          @else
            {{ $metalTabs->label() }}: {{ \App\Services\TradeReportMetal::NOTE }}
          @endif
        </p>
        @endif
        @endisset
