{{-- Edit Opening of a LOCKED opening, administrators only (EditopeningController + EditsLockedOpeningPieces,
     App\Services\OpeningPieceEditor): only the pieces still in stock can be corrected. --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)
@php($wacc = (int) $weight_accuracy)
@php($aacc = (int) $amount_accuracy)

@section('content')
<form method="post" action="{{ url('/editopening?id='.$id) }}" id="editopeningpieces">
  <x-edit-guard doc="opening" />
  @csrf
  {{-- the stored date and the save flag: the closing-date check (ClosingDateRules 'editopening') reads both --}}
  <input type="hidden" name="date" value="{{ date('d/m/Y', strtotime((string) $opening->date)) }}">
  <input type="hidden" name="saveeditopenning" value="1">

  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Openings</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <div class="row">
            <div class="col-md-8">
              <h3 class="card-title">Edit Opening — correct pieces <span class="badge badge-warning ml-1"><i class="fas fa-lock"></i> Locked</span></h3>
            </div>
            <div class="col-md-4">
              <h3 class="card-title" style="float:right"><b>{{ fetchbranchname($branch) }}</b></h3>
            </div>
          </div>
        </div>

        <div class="card-body">
          <div class="alert alert-info"><i class="fas fa-info-circle mr-1"></i> {{ \App\Services\OpeningPieceEditor::NOTE }}</div>

          <div class="row">
            <div class="col-md-4">
              <label>Opening #</label>
              <input type="text" class="form-control" value="{{ $id }}" readonly>
            </div>
            <div class="col-md-4">
              <label>From</label>
              <input type="text" class="form-control" value="{{ \App\Models\Party::nameOf($opening->from_party ?? 0) }}" readonly>
            </div>
            <div class="col-md-4">
              <label>Date</label>
              <input type="text" class="form-control" value="{{ date('d/m/Y', strtotime((string) $opening->date)) }}" readonly>
            </div>
          </div>

          @foreach ($lines as $line)
            @php($d = $line['row'])
            <div class="card card-outline card-secondary mt-4">
              <div class="card-header">
                <b>{{ $line['item_code'] }}</b> — {{ $d->description }}
                <span class="float-right">
                  {{ (int) $d->quantity }} Pcs |
                  G {{ number_format((float) $d->gweight, $wacc) }} g |
                  P {{ number_format((float) $d->pweight, $wacc) }} g |
                  Making {{ number_format((float) $d->totalmaking, $aacc) }} {{ fetchcurrencyabb(1) }}
                </span>
              </div>
              <div class="card-body p-0">
                @if ($line['barcodeable'] !== 1 || $line['pieces'] === [])
                  <p class="p-3 mb-0 text-muted">Not a barcoded item: this line stays as it is.</p>
                @else
                  <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                      <thead>
                        <tr>
                          <th>Barcode</th>
                          <th>Description</th>
                          <th>Purity</th>
                          <th>G.Weight</th>
                          <th>G.Weight Tag</th>
                          <th>P.Weight</th>
                          <th>Unit Making</th>
                          <th>Total Making</th>
                          <th>Remarks</th>
                          <th>Status</th>
                        </tr>
                      </thead>
                      <tbody>
                        @foreach ($line['pieces'] as $p)
                          @if ($p['editable'])
                            @php($n = 'piece['.$p['id'].']')
                            <tr class="piecerow">
                              <td><b>{{ $p['barcode'] }}</b></td>
                              <td><input type="text" class="form-control form-control-sm" name="{{ $n }}[description]" value="{{ old('piece.'.$p['id'].'.description', $p['description']) }}" maxlength="500" required></td>
                              <td><input type="number" class="form-control form-control-sm ppurity" name="{{ $n }}[purity]" value="{{ old('piece.'.$p['id'].'.purity', $p['purity']) }}" step="any" min="0" max="1" required></td>
                              <td><input type="number" class="form-control form-control-sm pgweight" name="{{ $n }}[gweight]" value="{{ old('piece.'.$p['id'].'.gweight', round($p['gweight'], $wacc)) }}" step="any" min="0" required></td>
                              <td><input type="number" class="form-control form-control-sm pgweighttag" name="{{ $n }}[gweighttag]" value="{{ old('piece.'.$p['id'].'.gweighttag', round($p['gweighttag'], $wacc)) }}" step="any" min="0"></td>
                              <td><input type="text" class="form-control form-control-sm ppweight" value="{{ number_format($p['pweight'], $wacc, '.', '') }}" tabindex="-1" readonly></td>
                              <td><input type="number" class="form-control form-control-sm punitmaking" name="{{ $n }}[unitmaking]" value="{{ old('piece.'.$p['id'].'.unitmaking', round($p['unitmaking'], $aacc)) }}" step="any" min="0"></td>
                              <td><input type="number" class="form-control form-control-sm ptotalmaking" name="{{ $n }}[totalmaking]" value="{{ old('piece.'.$p['id'].'.totalmaking', $p['totalmaking']) }}" step="any" min="0"></td>
                              <td><input type="text" class="form-control form-control-sm" name="{{ $n }}[remarks]" value="{{ old('piece.'.$p['id'].'.remarks', $p['remarks']) }}" maxlength="200"></td>
                              <td><span class="badge badge-success">{{ $p['status'] }}</span></td>
                            </tr>
                          @else
                            {{-- sold / layaway / Shopify: shown, never posted --}}
                            <tr class="text-muted">
                              <td><b>{{ $p['barcode'] }}</b></td>
                              <td>{{ $p['description'] }}</td>
                              <td>{{ $p['purity'] }}</td>
                              <td>{{ number_format($p['gweight'], $wacc) }}</td>
                              <td>{{ number_format($p['gweighttag'], $wacc) }}</td>
                              <td>{{ number_format($p['pweight'], $wacc) }}</td>
                              <td>{{ number_format($p['unitmaking'], $aacc) }}</td>
                              <td>{{ number_format($p['totalmaking'], $aacc) }}</td>
                              <td>{{ $p['remarks'] }}</td>
                              <td><span class="badge badge-secondary"><i class="fas fa-lock"></i> {{ $p['status'] }}</span></td>
                            </tr>
                          @endif
                        @endforeach
                      </tbody>
                    </table>
                  </div>
                @endif
              </div>
            </div>
          @endforeach
        </div>

        <div class="card-footer">
          <a href="{{ url('/viewopening?id='.$id) }}" class="btn btn-default btn-flat">Cancel</a>
          <button type="submit" class="btn btn-success btn-flat" id="saveeditopeningpieces" style="float:right">Save</button>
        </div>
      </div>
    </section>
  </div>
</form>
@endsection

@push('scripts')
<script>
$(function () {
  var wacc = {{ $wacc }};
  var aacc = {{ $aacc }};
  function num(v) { var n = parseFloat(String(v).replace(/,/g, '')); return isNaN(n) ? 0 : n; }

  // pure weight = gross x purity; total making = unit making x gross (and back): the opening page's rules
  $(document).on('change keyup', '.piecerow .pgweight, .piecerow .ppurity', function () {
    var row = $(this).closest('tr');
    row.find('.ppweight').val((num(row.find('.pgweight').val()) * num(row.find('.ppurity').val())).toFixed(wacc));
  });
  $(document).on('change keyup', '.piecerow .pgweight, .piecerow .punitmaking', function () {
    var row = $(this).closest('tr');
    row.find('.ptotalmaking').val((num(row.find('.punitmaking').val()) * num(row.find('.pgweight').val())).toFixed(aacc));
  });
  $(document).on('change', '.piecerow .pgweight', function () {
    $(this).closest('tr').find('.pgweighttag').val($(this).val());
  });
  $(document).on('change keyup', '.piecerow .ptotalmaking', function () {
    var row = $(this).closest('tr');
    var g = num(row.find('.pgweight').val());
    row.find('.punitmaking').val(g === 0 ? 0 : (num($(this).val()) / g).toFixed(aacc));
  });
});
</script>
@endpush
