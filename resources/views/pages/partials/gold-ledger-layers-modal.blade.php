{{--
  Gold Ledger reports (port-era, no legacy file — README "Gold ledger"): the cost layers one P&L line
  consumed, filled from /ajax/ajaxgoldledgerlayers?event=<id> (EventReport::allocations()). Every
  "Layers" button (.btngllayers, data-event) of the detail table opens it.

  @include('pages.partials.gold-ledger-layers-modal', ['labels' => ['title' => …, 'unit' => …, 'qty' => …, 'note' => …]])
--}}
<div class="modal fade" id="gllayersmodal" tabindex="-1" role="dialog" aria-labelledby="gllayerstitle" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="gllayerstitle">{{ $labels['title'] }} <small class="text-muted" id="gllayersref"></small></h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="gl-note">{{ $labels['note'] }}</p>
        <table class="table table-bordered table-sm gl-table" width="100%">
          <thead class="gl-head">
            <tr>
              <th>Layer date</th>
              <th>Layer from</th>
              <th>Barcode</th>
              <th>Cost basis</th>
              <th class="num">{{ $labels['unit'] }}</th>
              <th class="num">{{ $labels['qty'] }}</th>
              <th class="num">Cost ({{ $currency }})</th>
            </tr>
          </thead>
          <tbody id="gllayersrows">
            <tr><td colspan="7" class="text-center text-muted">Loading…</td></tr>
          </tbody>
          <tfoot>
            <tr class="gl-total">
              <td colspan="5">Total</td>
              <td class="num" id="gllayersqty"></td>
              <td class="num" id="gllayerscost"></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

@push('scripts')
<script>
$(document).ready(function () {
  function esc(value) {
    return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
  }

  $(document).on('click', '.btngllayers', function () {
    var event = $(this).data('event');
    $('#gllayersref').text('');
    $('#gllayersqty, #gllayerscost').text('');
    $('#gllayersrows').html('<tr><td colspan="7" class="text-center text-muted">Loading…</td></tr>');
    $('#gllayersmodal').modal('show');

    $.get('{{ url('/ajax/ajaxgoldledgerlayers') }}', { event: event }, function (data) {
      $('#gllayersref').text(data.event.reference + ' · ' + data.event.kind_label + ' · ' + data.event.date);
      if (!data.rows.length) {
        $('#gllayersrows').html('<tr><td colspan="7" class="text-center text-muted">This line consumed no cost layer.</td></tr>');
        return;
      }
      var html = '';
      $.each(data.rows, function (i, row) {
        var ref = row.url ? '<a href="' + esc(row.url) + '" target="_blank">' + esc(row.reference) + '</a>' : esc(row.reference);
        html += '<tr>'
          + '<td>' + esc(row.date) + '</td>'
          + '<td>' + ref + (row.repointed ? ' <span class="badge badge-info" title="Re-homed onto this layer when its first layer was edited">re-homed</span>' : '') + '</td>'
          + '<td>' + esc(row.barcode) + '</td>'
          + '<td>' + esc(row.basis) + '</td>'
          + '<td class="num">' + esc(row.unit_cost) + '</td>'
          + '<td class="num">' + esc(row.qty) + ' <b>g</b></td>'
          + '<td class="num">' + esc(row.cost) + '</td>'
          + '</tr>';
      });
      $('#gllayersrows').html(html);
      $('#gllayersqty').html(esc(data.totals.qty) + ' <b>g</b>');
      $('#gllayerscost').text(data.totals.cost);
    }).fail(function () {
      $('#gllayersrows').html('<tr><td colspan="7" class="text-center text-danger">The layers could not be loaded.</td></tr>');
    });
  });
});
</script>
@endpush
