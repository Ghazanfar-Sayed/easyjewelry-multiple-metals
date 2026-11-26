{{-- Port of viewopeningsm.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Openings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Openings</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/openmetal'.$branchgetid) }}">Open Metal</a>
        </div>
        <div class="card-body">

        @if ($showmetals)
          {{-- the openings holding that metal; their weights and the totals show that metal's part only --}}
          <form method="get" action="{{ url('/viewopeningsm') }}" class="form-inline mb-3" id="openingmetalfilter">
            <label for="openingmetal" class="mr-2"><b>Metal</b></label>
            <select name="metal" id="openingmetal" class="form-control" onchange="this.form.submit()">
              <option value="">All metals</option>
              @foreach ($metals as $metalid => $label)
                <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
              @endforeach
            </select>
          </form>
        @endif

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Opening ID</th>
                    <th>From</th>
                    {{-- Fix / Unfix and Hedge (App\Support\OpeningPricing) --}}
                    <th>Type</th>
                    <th>Hedge</th>
                    @if ($showmetals)
                    <th>Metal</th>
                    @endif
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Barcoding Status</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $r)
                @php($rowopening = $r['opening'])
                @php($rowmetals = $r['metals'])
                {{-- a metal chosen: that metal's part; several metals: each with its own weight; else as stored --}}
                @php($part = $r['part'])
                @php($splitrow = $r['splitrow'])
                <tr>
                    <td data-sort="{{ strtotime($rowopening->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($rowopening->date)) }}<b></font></td>
                    <td><b>{{ $rowopening->id }}<b></td>
                    <td>{{ \App\Models\Party::nameOf($rowopening->from_party) }}</td>
                    <td>
                      <span class="badge {{ \App\Support\OpeningPricing::isFix($rowopening) ? 'badge-success' : 'badge-secondary' }}">{{ \App\Support\OpeningPricing::TYPES[\App\Support\OpeningPricing::type($rowopening->openingtype)] }}</span>
                      @if (\App\Support\OpeningPricing::priced($rowopening->openingtype, $rowopening->openinghedgetype))
                        <br><small title="Metal value at the opening's rate">{{ number_format((float) $rowopening->totalmetalvalue, $amount_accuracy) }} {{ fetchcurrencyabb(1) }}</small>
                      @endif
                    </td>
                    <td>{{ \App\Support\OpeningPricing::HEDGES[\App\Support\OpeningPricing::hedge($rowopening->openingtype, $rowopening->openinghedgetype)] }}</td>
                    @if ($showmetals)
                    <td class="ej-metal">
                      @if ($part !== null)
                        {{ \App\Support\Metal::label($metal) }}
                      @elseif ($splitrow)
                        {{ \App\Support\MetalDocumentSplit::format($rowmetals, 'gweight', $weight_accuracy) }}
                      @else
                        {{ \App\Support\MetalDocumentSplit::names($rowmetals) }}
                      @endif
                    </td>
                    @endif
                    @if ($part !== null)
                    <td>{{ (float) $part['quantity'] }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $part['gweight'], $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $part['pweight'], $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $part['totalmaking'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    @elseif ($splitrow)
                    <td>{{ $rowopening->totalquantity }} <b>Pc(s)</b></td>
                    <td data-sort="{{ (float) $rowopening->totalgweight }}">{{ \App\Support\MetalDocumentSplit::format($rowmetals, 'gweight', $weight_accuracy) }}</td>
                    <td data-sort="{{ (float) $rowopening->totalpweight }}">{{ \App\Support\MetalDocumentSplit::format($rowmetals, 'pweight', $weight_accuracy) }}</td>
                    <td>{{ number_format((float) $rowopening->totalmaking, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    @else
                    <td>{{ $rowopening->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowopening->totalgweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowopening->totalpweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowopening->totalmaking, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    @endif

                    <td>{!! $r['status'] !!} <a type="button" href="{{ url('/barcodeitemsshow?type='.$type.'&id='.$rowopening->id) }}" class="btn btn-primary btn-sm" style="float:right"><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ $r['creator'] }}</td>
                    <td><b>{{ $r['branchname'] }}</b></td>
                    <td>
                    <a type="button" href="{{ url('/viewopening?id='.$rowopening->id) }}"    class="btn btn-primary btnviewviewopening" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/metalopeningaudit?opening='.$rowopening->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editopening?id='.$rowopening->id) }}"    class="btn btn-warning btneditviewopening" style="width:100%" {{ $r['editdisabled'] }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowopening->id }}"  class="btn btn-danger btndeleteviewopening" style="width:100%" {{ $r['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                </tr>
            @endforeach

            </tbody>

            <tfoot>
              @if ($showmetals)
              {{-- one line per metal: grams of different metals are never added --}}
              @foreach ($metaltotals as $metalid => $mt)
              <tr class="ej-metal-total" data-metal="{{ $metalid }}">
                <th colspan="5"></th>
                <th>{{ \App\Support\Metal::label($metalid) }}</th>
                <th>{{ (float) $mt['quantity'] }} <b>PC(s)</b></th>
                <th>{{ number_format((float) $mt['gweight'], $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format((float) $mt['pweight'], $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format((float) $mt['totalmaking'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                <th colspan="6"></th>
              </tr>
              @endforeach
              @else
              <tr>
                <th colspan="5"></th>
                <th>{{ $totalquantiy }} <b>PC(s)</b></th>
                <th>{{ number_format((float) $totalgweight, $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format((float) $totalpweight, $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format((float) $totalmaking, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                <th colspan="6"></th>
              </tr>
              @endif
            </tfoot>

        </table>

        {{-- grouped by metal, then karat / fineness; one total per metal (several metals: no grand total of grams) --}}
        @php($onemetal = count($karat_totals) <= 1)
        <table id="tablebykarat" class="table table-bordered" width="100%" style="margin-top:50px">
  <thead>
        <tr>
            <th>Karat</th>
            <th>Total Weight</th>
            <th>Total Making</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($karat_totals as $metalid => $group)
            @if (! $onemetal)
            <tr class="ej-karat-metal" data-metal="{{ $metalid }}">
                <td><b>{{ $group['label'] }}</b></td>
                <td></td>
                <td></td>
            </tr>
            @endif
            @foreach ($group['karats'] as $karat => $totals)
            <tr>
                <td>{{ \App\Support\MetalDocumentSplit::karatLabel($metalid, (string) $karat) }}</td>
                <td>{{ number_format($totals['gweight'], $weight_accuracy) }} <b>g</b></td>
                <td>{{ number_format($totals['making'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
            </tr>
            @endforeach
            @if (! $onemetal)
            <tr class="ej-karat-metal-total" data-metal="{{ $metalid }}">
                <th>Total {{ $group['label'] }}</th>
                <th>{{ number_format($group['gweight'], $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format($group['making'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
            </tr>
            @endif
        @endforeach
    </tbody>
    @if ($onemetal)
    @php($group = $karat_total)
    <tfoot>
        <tr>
            <th>Total</th>
            <th>{{ number_format($group['gweight'], $weight_accuracy) }} <b>g</b></th>
            <th>{{ number_format($group['making'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
        </tr>
    </tfoot>
    @endif
</table>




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
$(document).ready (function (){
    // the Metal column (a branch that trades several metals) shifts the exported columns by one
    var openingexportcolumns = {!! json_encode($showmetals ? range(0, 10) : range(0, 9)) !!};
    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [[0,'desc'], [1,'desc'] ],

        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', footer: true, exportOptions: {columns: openingexportcolumns}, title : 'Metal Openings' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', footer: true, exportOptions: {columns: openingexportcolumns}, title : 'Metal Openings'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', footer: true, exportOptions: {columns: openingexportcolumns}, title : 'Metal Openings' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', footer: true , exportOptions: {columns: openingexportcolumns}, title : 'Metal Openings'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', footer: true , exportOptions: {columns: openingexportcolumns}, title : 'Metal Openings'  }
]
    });


       var table = $('#tablebykarat').DataTable( {
        "sorting": false,
        // rows stay in the metal / karat order of the server (a metal heading, its karats, its total)
        "ordering": false,
        "paging": false,
        "searching": false


    });
    $('#table').on('click','.btndeleteviewopening', function() {

                    var ptype = 14;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the opening !",
                            icon: "warning",
                            buttons: true,
                            dangerMode: true,
                          })
                          .then((willDelete) => {
                            if (willDelete) {

                                      $.ajax({

                                url:'{{ url('/ajax/ajaxdelete') }}',
                                type:'post',
                                data:{id:pid,type:ptype},
                                success:function(data){

                                  location.reload();
                                }

                                });
                    }
                    });

});


});
</script>
@endpush
