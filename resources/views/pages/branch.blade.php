{{-- Port of branch.php --}}
@extends('layouts.app')

@php
  $branchname = $rowbranch->name ?? '';
  // "Main Branch — Silver" on a branch trading more than one metal (App\Support\MetalTabs)
  $reporttitle = $metalTabs->title($branchname);
  // the zero / non-zero switch stays on the open metal tab
  $metalquery = $metalTabs->show() ? '&metal='.urlencode($metalTabs->current) : '';

  // Legacy status badges of the Purity Accuracy modal
  // null: no check (a metal other than Gold whose items have no standard purity)
  $statusBadge = fn (?bool $is_match) => match ($is_match) {
      true => '<span class="badge badge-success" style="font-size: 0.95rem; padding: 5px 10px;"><i class="fas fa-check-circle"></i> OK</span>',
      false => '<span class="badge badge-danger" style="font-size: 0.95rem; padding: 5px 10px;"><i class="fas fa-times-circle"></i> X</span>',
      null => '<span class="badge badge-secondary" style="font-size: 0.95rem; padding: 5px 10px;" title="The items have no standard purity">No standard</span>',
  };
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Branches</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $reporttitle }}</h3>
        </div>
        <div class="card-body">

        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        <!-- ACTION BUTTONS: colorful, bold, bigger buttons taking 1/4 (25%) of the page width -->
        <div class="mb-4 text-center">
            @if ($show_zero)
                <a href="{{ url('/branch?branch='.$branch.$metalquery) }}" class="btn btn-lg shadow-lg text-white mr-2" style="width: 25%; font-size: 1.25rem; font-weight: 900; background: linear-gradient(135deg, #ff416c, #ff4b2b); border: none; border-radius: 8px; padding: 12px;">
                    <i class="fas fa-eye-slash"></i> HIDE ZERO ITEMS
                </a>
            @else
                <a href="{{ url('/branch?branch='.$branch.'&show_zero=1'.$metalquery) }}" class="btn btn-lg shadow-lg text-white mr-2" style="width: 25%; font-size: 1.25rem; font-weight: 900; background: linear-gradient(135deg, #11998e, #38ef7d); border: none; border-radius: 8px; padding: 12px;">
                    <i class="fas fa-eye"></i> SHOW ZERO ITEMS
                </a>
            @endif

            <!-- Check Purity Accuracy Button -->
            <button type="button" class="btn btn-lg shadow-lg text-white" data-toggle="modal" data-target="#purityAccuracyModal" style="width: 25%; font-size: 1.25rem; font-weight: 900; background: linear-gradient(135deg, #3a7bd5, #3a6073); border: none; border-radius: 8px; padding: 12px;">
                <i class="fas fa-calculator"></i> Check Purity Accuracy
            </button>
        </div>

        <table class="table table-bordered" id="table" width="100%">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Karat</th>
                    <th>Item Code</th>
                    <th>Description</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Barcoding Status</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($grouped_items as $karat => $items)
              @php($k = $karat_totals[$karat])

              <!-- Header partition row for each Karat group -->
              <tr class="bg-light font-weight-bold">
              <td colspan="10" class="text-primary" style="font-size: 1.1rem; font-weight: 800;"><i class="fas fa-gem"></i> <b>{{ $k['label'] }}</b></td>
              </tr>

              @foreach ($items as $item)
                  <tr>
                  <td><b>{{ $item->id }}</b></td>
                  <td>{{ $item->karat }}</td>
                  <td>{{ $item->item_code }}</td>
                  <td>{{ $item->description }}</td>
                  <td>{{ number_format((float) $item->calc_qty, 0) }} <b>Pc(s)</b></td>
                  <td>{{ number_format((float) $item->calc_gweight, $weight_accuracy) }} <b>g</b></td>
                  <td>{{ number_format((float) $item->calc_pweight, $weight_accuracy) }} <b>g</b></td>
                  <td style="font-weight: 800; white-space: nowrap;">{{ number_format((float) $item->calc_totalmaking, $amount_accuracy) }}</td>
                  <td>{!! $item->barcoding_status !!}</td>
                  {!! $item->view_td !!}
                  </tr>
              @endforeach

              <!-- Subtotal row per Karat partitioned group (Extra Bold, Large Red Text) -->
              <tr style="color: #d9534f; font-weight: 900; font-size: 1.25rem; background-color: #fce8e6; border-top: 2px solid #dc3545; border-bottom: 2px solid #dc3545;">
              <td colspan="4" align="right" style="font-weight: 900;">Total for {{ $k['label'] }}:</td>
              <td style="font-weight: 900;">{{ number_format((float) $k['qty'], 0) }} Pc(s)</td>
              <td style="font-weight: 900;">{{ number_format((float) $k['gweight'], $weight_accuracy) }} g</td>
              <td style="font-weight: 900;">{{ number_format((float) $k['pweight'], $weight_accuracy) }} g
                  <span class="badge bg-white text-danger border border-danger ml-2" style="font-size: 0.9rem; padding: 4px 8px; border-radius: 4px;">Purity: {{ number_format((float) $k['purity'], 3) }}</span>
              </td>
              <td style="font-weight: 900; white-space: nowrap;">{{ number_format((float) $k['totalmaking'], $amount_accuracy) }}</td>
              <td colspan="2"></td>
              </tr>
            @endforeach
            </tbody>

            <tfoot>
              <!-- Grand Total Row (Extra Large & Maximum Weight) -->
              <tr class="table-dark" style="font-weight: 900; font-size: 1.35rem; background-color: #1a252f; color: #ffffff;">
                  <th colspan="4" style="text-align: right; font-weight: 900; font-size: 1.35rem; padding: 12px;">Grand Total:</th>
                  <th style="font-weight: 900; font-size: 1.35rem; padding: 12px;">{{ number_format((float) $grand['qty'], 0) }} Pc(s)</th>
                  <th style="font-weight: 900; font-size: 1.35rem; padding: 12px;">{{ number_format((float) $grand['gweight'], $weight_accuracy) }} g</th>
                  <th style="font-weight: 900; font-size: 1.35rem; padding: 12px;">{{ number_format((float) $grand['pweight'], $weight_accuracy) }} g
                      <span class="badge bg-dark text-white border border-light ml-2" style="font-size: 0.9rem; padding: 4px 8px; border-radius: 4px;">Purity: {{ number_format((float) $grand['purity'], 3) }}</span>
                  </th>
                  <th style="font-weight: 900; font-size: 1.35rem; padding: 12px;">{{ number_format((float) $grand['totalmaking'], $amount_accuracy) }}</th>
                  <th></th>
                  <th></th>
              </tr>
            </tfoot>
        </table>

        </div>
      </div>
    </section>
  </div>
@endsection

@push('modals')
<!-- PURITY ACCURACY MODAL -->
<div class="modal fade" id="purityAccuracyModal" tabindex="-1" role="dialog" aria-labelledby="purityAccuracyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">

            <!-- Modal Header -->
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title font-weight-bold" id="purityAccuracyModalLabel">
                    <i class="fas fa-calculator"></i> Purity Summary &amp; Accuracy Report - {{ $reporttitle }}
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body p-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover text-center" style="font-size: 1.15rem;">
                        <thead class="thead-dark" style="font-size: 1.2rem;">
                            <tr>
                                <th>Karat Group</th>
                                <th>Total Quantity</th>
                                <th>Total Gross Weight</th>
                                <th>Total Pure Weight</th>
                                <th>Total Making</th>
                                <th>Calculated Purity</th>
                                <th>Accuracy Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($karat_totals as $karat => $summary)
                            <tr>
                                <td class="font-weight-bold text-left"><i class="fas fa-gem text-primary"></i> {{ $summary['label'] }}</td>
                                <td>{{ number_format((float) $summary['qty'], 0) }} Pc(s)</td>
                                <td>{{ number_format((float) $summary['gweight'], $weight_accuracy) }} g</td>
                                <td>{{ number_format((float) $summary['pweight'], $weight_accuracy) }} g</td>
                                <td class="font-weight-bold">{{ number_format((float) $summary['totalmaking'], $amount_accuracy) }}</td>
                                <td><span class="badge badge-success font-weight-bold" style="font-size: 1.1rem; padding: 6px 12px;">{{ number_format((float) $summary['purity'], 3) }}</span></td>
                                <td>{!! $statusBadge($summary['is_match']) !!}</td>
                            </tr>
                        @endforeach
                        </tbody>

                        <!-- Modal Grand Total -->
                        <tfoot style="background-color: #1a252f; color: #ffffff; font-size: 1.25rem; font-weight: 900;">
                            <tr>
                                <td style="text-align: right;">Grand Total:</td>
                                <td>{{ number_format((float) $grand['qty'], 0) }} Pc(s)</td>
                                <td>{{ number_format((float) $grand['gweight'], $weight_accuracy) }} g</td>
                                <td>{{ number_format((float) $grand['pweight'], $weight_accuracy) }} g</td>
                                <td>{{ number_format((float) $grand['totalmaking'], $amount_accuracy) }}</td>
                                <td><span class="badge badge-warning text-dark font-weight-bold" style="font-size: 1.2rem; padding: 6px 14px;">{{ number_format((float) $grand['purity'], 3) }}</span></td>
                                <td>-</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-lg font-weight-bold px-4" data-dismiss="modal"><i class="fas fa-times"></i> Close</button>
            </div>

        </div>
    </div>
</div>
@endpush

@push('scripts')
<script>
$(document).ready(function () {
    var table = $('#table').DataTable({
        "scrollX": true,
        "paging": false,       // Shows all partitions on a single page
        "ordering": false,     // Keeps the PHP-built group ordering intact
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary', title: @json($reporttitle), footer: true },
            { extend: 'csv', className: 'btn btn-primary', title: @json($reporttitle), footer: true },
            { extend: 'excel', className: 'btn btn-primary', title: @json($reporttitle), footer: true },
            { extend: 'pdf', className: 'btn btn-primary', title: @json($reporttitle), footer: true },
            { extend: 'print', className: 'btn btn-primary', title: @json($reporttitle), footer: true }
        ]
    });

    $('.bteneditviewitem').on('click', function() {
        var ptype = 7;
        var pid = $(this).attr("id");

        $.ajax({
            url: "{{ url('/ajax/ajaxedit') }}",
            method: "get",
            data: { id: pid, type: ptype },
            success: function(data) {
                $('#edititemid').val(data['id']);
                $('#itemcodeedititem').val(data['item_code']);
                AutoNumeric.getAutoNumericElement('#standard_purityedititem').set(data['standard_purity']);
                AutoNumeric.getAutoNumericElement('#actual_purityedititem').set(data['actual_purity']);
                $('#taxableedititem').val(data['taxable']);
                $('#barcodeableedititem').val(data['barcodeable']);
                $('#descriptionedititem').val(data['description']);
                $('#categoryedititem').val(data['category_id'] || '');
                $('#metaltypeedititem').val(data['metal_type_id'] || {{ \App\Support\Metal::GOLD }});
                window.ejItemMetalToggle('#metaltypeedititem', data['karat']);
                $('#vatcodeedititem').val(data['vat_code_id'] || '');
            }
        });

        $('#edititemmodal').modal('show');
    });

    $('.btndeleteviewitem').on('click', function() {
        var ptype = 7;
        var ptdh = $(this);
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the item !",
            icon: "warning",
            buttons: true,
            dangerMode: true,
        }).then((willDelete) => {
            if (willDelete) {
                $.ajax({
                    url: '{{ url('/ajax/ajaxdelete') }}',
                    type: 'post',
                    data: { id: pid, type: ptype },
                    success: function(data) {
                        ptdh.parents('tr').hide();
                    }
                });
            }
        });
    });
});
</script>
@endpush
