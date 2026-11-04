{{-- Port-era feature, no legacy file — one Metal Revaluation, read-only --}}
@extends('layouts.app')
@use('App\Support\LegacyAccess')

@section('content')

  <div class="content-wrapper">

    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>
              Revaluation #{{ $row->id }}
              @if ($posted)
                <span class="badge badge-success">Posted</span>
              @else
                <span class="badge badge-warning">Draft</span>
              @endif
            </h1>
          </div>
          <div class="col-sm-6" style="text-align:right">
            <a href="{{ url('/metalrevaluationreport?id='.$row->id) }}" target="_blank"
               class="btn btn-success btnprintviewmetalrevaluation">
              <i class="fas fa-print"></i> Print
            </a>
            @if ($role == 1)
              <a href="{{ url('/metalrevaluationaudit?revaluation='.$row->id) }}" class="btn btn-info">
                <i class="fas fa-history"></i> Audit Log
              </a>
            @endif
            <a href="{{ url('/viewmetalrevaluations') }}" class="btn btn-default">
              <i class="fas fa-list"></i> All Revaluations
            </a>
          </div>
        </div>
      </div>
    </section>

    <section class="content">

      @if (! $posted)
        <div class="callout callout-warning">
          <h5>This is a draft — stock has not changed yet</h5>
          <p>
            The figures below are what <b>will</b> be written to stock when this revaluation is
            approved and posted. Pieces that are sold, put on layaway or re-weighed by somebody
            else in the meantime are skipped at that point and reported. Non-barcoded stock is
            revalued as one aggregate per item and branch and is applied as a signed difference,
            so that skip concerns barcoded pieces only.
          </p>
        </div>
      @endif

      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Revaluation</h3>
        </div>

        <div class="card-body">

          <div class="row">
            <div class="col-md-3">
              <label>Date</label>
              <input type="text" class="form-control" value="{{ date('d/m/Y', strtotime((string) $row->date)) }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Reference</label>
              <input type="text" class="form-control" value="{{ $row->reference }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Branch</label>
              <input type="text" class="form-control" value="{{ $branch_name }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Description</label>
              <input type="text" class="form-control" value="{{ $row->description }}" readonly>
            </div>
          </div>

          <br>

          <div class="row">
            <div class="col-md-3">
              <label>Entered by</label>
              <input type="text" class="form-control" value="{{ $creator }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Created</label>
              <input type="text" class="form-control"
                     value="{{ ! empty($row->created_at) ? date('d/m/Y h:i A', strtotime($row->created_at)) : '' }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Posted by</label>
              <input type="text" class="form-control" value="{{ $poster }}" readonly>
            </div>
            <div class="col-md-3">
              <label>Posted at</label>
              <input type="text" class="form-control"
                     value="{{ ! empty($row->posted_at) ? date('d/m/Y h:i A', strtotime($row->posted_at)) : '' }}" readonly>
            </div>
          </div>

          <br>

          <div class="table-responsive">
            <table class="table table-bordered table-striped table-sm" id="table">
              <thead>
                <tr>
                  <th>Kind</th>
                  <th>Barcode</th>
                  <th>Description</th>
                  <th>Purity</th>
                  <th>Qty</th>
                  <th>G.Weight</th>
                  <th>New G.Weight</th>
                  <th>Weight difference</th>
                  <th>Unit making</th>
                  <th>New unit making</th>
                  <th>Making amount</th>
                  <th>New amount</th>
                  <th>Amount difference</th>
                  <th>Reason</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($lines as $line)
                  <tr>
                    <td>
                      @if ((int) $line->barcodeable === 1)
                        <span class="badge badge-info">Barcode</span>
                      @else
                        <span class="badge badge-secondary">Non-barcode</span>
                      @endif
                    </td>
                    <td>{{ (string) $line->barcode !== '' ? $line->barcode : '-' }}</td>
                    <td>{{ $line->description }}</td>
                    <td>{{ $line->purity }}</td>
                    <td>{{ (int) $line->quantity }}</td>
                    <td>{{ number_format((float) $line->old_gweight, $weight_accuracy) }}</td>
                    <td><b>{{ number_format((float) $line->new_gweight, $weight_accuracy) }}</b></td>
                    @php($wd = (float) $line->weight_difference)
                    <td style="@if ($wd < 0) color:red @elseif ($wd > 0) color:blue @endif">
                      {{ ($wd > 0 ? '+' : '').number_format($wd, $weight_accuracy) }}
                    </td>
                    <td>{{ number_format((float) $line->old_unitmaking, $amount_accuracy) }}</td>
                    <td>
                      {{ number_format((float) $line->new_unitmaking, $amount_accuracy) }}
                      @if ((int) $line->making_overridden === 1)
                        <i class="fas fa-pen" title="The new amount was typed, so the rate was back-solved from it"></i>
                      @endif
                    </td>
                    <td>{{ number_format((float) $line->old_making, $amount_accuracy) }}</td>
                    <td><b>{{ number_format((float) $line->new_making, $amount_accuracy) }}</b></td>
                    @php($ad = (float) $line->amount_difference)
                    <td style="@if ($ad < 0) color:red @elseif ($ad > 0) color:blue @endif">
                      {{ ($ad > 0 ? '+' : '').number_format($ad, $amount_accuracy) }}
                    </td>
                    <td>{{ $line->reason }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

        </div>
        <!-- /.card-body -->

        {{-- Step 6: the summary --}}
        <div class="card-footer">
          <div class="row">
            <div class="col-md-2">
              <label>Rows changed</label>
              <input type="text" class="form-control" value="{{ (int) $row->line_count }}" readonly>
            </div>
            <div class="col-md-2">
              <label>Old G.Weight</label>
              <input type="text" class="form-control" value="{{ number_format((float) $row->old_gweight, $weight_accuracy) }}" readonly>
            </div>
            <div class="col-md-2">
              <label>New G.Weight</label>
              <input type="text" class="form-control" value="{{ number_format((float) $row->new_gweight, $weight_accuracy) }}" readonly>
            </div>
            <div class="col-md-2">
              <label>Weight difference</label>
              <input type="text" class="form-control" value="{{ number_format((float) $row->weight_difference, $weight_accuracy) }}" readonly>
            </div>
            <div class="col-md-2">
              <label>Old making</label>
              <input type="text" class="form-control" value="{{ number_format((float) $row->old_making, $amount_accuracy) }}" readonly>
            </div>
            <div class="col-md-2">
              <label>Amount difference</label>
              <input type="text" class="form-control" value="{{ number_format((float) $row->amount_difference, $amount_accuracy) }}" readonly>
            </div>
          </div>

          @if (! $posted && LegacyAccess::can('metal_revaluation.approve'))
            <br>
            {{-- Step 7: the only action that writes stock --}}
            <form method="post" action="{{ url('/postmetalrevaluation?id='.$row->id) }}" id="postform">
              @csrf
              <x-edit-guard doc="metal_revaluation" :id="$row->id" />
              {{-- The submit flag has to be a hidden input, NOT just the button's name: the
                   confirmation dialog submits this form programmatically, and a jQuery .submit()
                   does not carry a submit button's name/value - so the POST would arrive without
                   it and MetalrevaluationController::post() would bounce straight back. The
                   ClosingDateRules::FORMS guard also keys on this field being present. --}}
              <input type="hidden" name="postmetalrevaluation" value="1">
              <input type="hidden" name="revaluationid" value="{{ $row->id }}">
              <input type="hidden" name="date" value="{{ date('d/m/Y', strtotime((string) $row->date)) }}">
              <button type="submit" id="btnpost"
                      class="btn btn-success btn-flat" style="float:right">
                <i class="fas fa-check-double"></i> Approve &amp; Post
              </button>
            </form>
          @endif

          @if (! $posted && ! LegacyAccess::can('metal_revaluation.approve'))
            <br>
            <div class="callout callout-info" style="margin-bottom:0">
              Approving a revaluation needs the <b>Approve &amp; Post</b> permission.
            </div>
          @endif
        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
  </div>

@endsection

@push('scripts')
<script>
$(document).ready(function () {

  $('#btnpost').on('click', function (e) {
    e.preventDefault();

    swal({
      title: "Approve and post this revaluation?",
      text: "This writes the new weights and making amounts onto stock. It cannot be undone — a mistake is corrected by entering another revaluation.",
      icon: "warning",
      buttons: true,
    })
    .then((ok) => {
      if (ok) {
        $('#postform').off('submit').submit();
      }
    });
  });

});
</script>
@endpush
