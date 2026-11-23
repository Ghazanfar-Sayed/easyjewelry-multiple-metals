{{-- E-invoicing register (B2): the Post confirmation of the Classic UI, shared by the register (/einvoicing,
     one row or "Post selected") and the document view pages (partials/einvoice-status). Pushed once to the
     layout's scripts stack, so it is never inside a page's own <form>.

     ejEinvoicePost(docs) opens it for one or more documents (EInvoiceUi::confirmDoc() arrays): it names
     them (number, type, party, date, VAT, total; a list + totals for several), shows the permanent-posting
     warning, asks for the tick AND the word POST (capital letters), a reason when any is past its deadline
     (one reason for all) and the closing-date password when a date is in a closed period. The Post button
     stays disabled until all of that is filled in; POST /einvoicepost checks it all again. --}}
<div class="modal fade" id="ejEinvoicePostModal" tabindex="-1" role="dialog" aria-labelledby="ejEinvoicePostTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <form method="post" action="{{ url('/einvoicepost') }}" class="modal-content" id="ejEinvoicePostForm" autocomplete="off">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title" id="ejEinvoicePostTitle">Post</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <div id="ejEinvoiceDocs"></div>
        <div class="table-responsive">
          <table class="table table-sm table-bordered mb-3" id="ejEinvoiceTable">
            <thead class="thead-light"><tr><th>Number</th><th>Type</th><th>Party</th><th>Date</th><th class="text-right">VAT</th><th class="text-right">Total</th></tr></thead>
            <tbody></tbody>
            <tfoot></tfoot>
          </table>
        </div>

        <p class="text-danger font-weight-bold mb-3" id="ejEinvoiceWarning">{{ \App\Support\EInvoiceUi::WARNING }}</p>

        <div class="alert alert-danger d-none" id="ejEinvoiceFiled"></div>

        <div class="form-group d-none" id="ejEinvoiceLateGroup">
          <label for="ejEinvoiceReason" class="text-danger" id="ejEinvoiceLateText"></label>
          <textarea name="late_reason" id="ejEinvoiceReason" class="form-control" rows="2" maxlength="{{ \App\Services\EInvoice\PostingService::MAX_REASON }}" placeholder="Reason for posting late"></textarea>
        </div>

        <div class="form-group d-none" id="ejEinvoiceClosingGroup">
          <label for="ejEinvoicePassword">Closing-date password</label>
          <input type="password" name="closing_password" id="ejEinvoicePassword" class="form-control" autocomplete="off">
          <small class="form-text text-muted" id="ejEinvoiceClosingText"></small>
        </div>

        <div class="custom-control custom-checkbox mb-2">
          <input type="checkbox" class="custom-control-input" id="ejEinvoiceUnderstood" name="understood" value="1">
          <label class="custom-control-label" for="ejEinvoiceUnderstood">{{ \App\Support\EInvoiceUi::TICK }}</label>
        </div>
        <div class="form-group mb-0">
          <label for="ejEinvoiceWord">Type <strong>POST</strong> to confirm</label>
          <input type="text" name="confirm_word" id="ejEinvoiceWord" class="form-control" style="max-width:200px" autocomplete="off" spellcheck="false">
        </div>
        <div id="ejEinvoiceKeys"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger" id="ejEinvoiceSubmit" disabled><i class="fas fa-lock"></i> <span>Post</span></button>
      </div>
    </form>
  </div>
</div>
<script>
(function ($) {
  var passwordSet = @json(\App\Support\ClosingDate::instance()->passwordSet());
  var state = { late: 0, password: false, blocked: false };

  function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }

  function ready() {
    var ok = $('#ejEinvoiceUnderstood').is(':checked') && $('#ejEinvoiceWord').val() === 'POST' && !state.blocked;
    if (state.late > 0 && $.trim($('#ejEinvoiceReason').val()) === '') { ok = false; }
    if (state.password && $('#ejEinvoicePassword').val() === '') { ok = false; }
    $('#ejEinvoiceSubmit').prop('disabled', !ok);
  }

  /** docs: EInvoiceUi::confirmDoc() arrays; totals: {vat, total} formatted (several documents) */
  window.ejEinvoicePost = function (docs, totals) {
    if (!docs || !docs.length) { swal('Nothing selected', 'Tick the drafts to post first.', 'info'); return; }
    var $body = $('#ejEinvoiceTable tbody').empty(), $foot = $('#ejEinvoiceTable tfoot').empty(), $keys = $('#ejEinvoiceKeys').empty();
    var late = [], closed = [], filed = [];
    $.each(docs, function (i, d) {
      $body.append('<tr><td class="font-weight-bold">' + esc(d.number) + '</td><td>' + esc(d.type) + '</td><td>' + esc(d.party) + '</td><td>' + esc(d.date)
        + '</td><td class="text-right">' + esc(d.vat) + '</td><td class="text-right">' + esc(d.total) + '</td></tr>');
      $keys.append($('<input type="hidden" name="docs[]">').val(d.key));
      if (d.late > 0) { late.push(d); }
      if (d.closed) { closed.push(d); }
      if (d.filed) { filed.push(d); }
    });
    if (docs.length > 1) {
      $foot.append('<tr class="font-weight-bold"><td colspan="4">' + docs.length + ' documents</td><td class="text-right">' + esc(totals && totals.vat)
        + '</td><td class="text-right">' + esc(totals && totals.total) + '</td></tr>');
    }
    $('#ejEinvoicePostTitle').text(docs.length === 1 ? 'Post ' + docs[0].type.toLowerCase() + ' ' + docs[0].number : 'Post ' + docs.length + ' documents');
    $('#ejEinvoiceSubmit span').text(docs.length === 1 ? 'Post' : 'Post ' + docs.length + ' documents');

    state.late = late.length;
    if (late.length) {
      var most = Math.max.apply(null, $.map(late, function (d) { return d.late; }));
      $('#ejEinvoiceLateText').text(docs.length === 1
        ? 'This document is ' + most + ' day' + (most === 1 ? '' : 's') + ' late (past its 13-day deadline): enter the reason for posting it late.'
        : late.length + ' of these documents are late (up to ' + most + ' days): one reason serves all of them.');
    }
    $('#ejEinvoiceLateGroup').toggleClass('d-none', !late.length);

    state.password = closed.length > 0 && passwordSet;
    $('#ejEinvoiceClosingGroup').toggleClass('d-none', !state.password);
    $('#ejEinvoiceClosingText').text(closed.length ? closed[0].closing_message : '');

    // a filed VAT period: nothing opens it — one document is refused outright, several post without it
    state.blocked = filed.length === docs.length || (closed.length > 0 && !passwordSet && closed.length + filed.length === docs.length);
    var refusals = $.map(filed.concat(passwordSet ? [] : closed), function (d) { return esc(d.number) + ': ' + esc(d.closing_message); });
    $('#ejEinvoiceFiled').html(refusals.join('<br>') + (refusals.length && !state.blocked ? '<br><em>These will be refused; the others are posted.</em>' : ''))
      .toggleClass('d-none', !refusals.length);

    $('#ejEinvoiceUnderstood').prop('checked', false);
    $('#ejEinvoiceWord, #ejEinvoiceReason, #ejEinvoicePassword').val('');
    ready();
    $('#ejEinvoicePostModal').modal('show');
  };

  $(document).on('input change', '#ejEinvoiceUnderstood, #ejEinvoiceWord, #ejEinvoiceReason, #ejEinvoicePassword', ready);
  $(document).on('submit', '#ejEinvoicePostForm', function () {
    ready();
    if ($('#ejEinvoiceSubmit').prop('disabled')) { return false; }
    $('#ejEinvoiceSubmit').prop('disabled', true);
  });
  // the buttons carry their documents: data-einvoice-docs = [confirmDoc, ...]
  $(document).on('click', '[data-einvoice-docs]', function (e) {
    e.preventDefault();
    window.ejEinvoicePost($(this).data('einvoice-docs'), $(this).data('einvoice-totals'));
  });
})(jQuery);
</script>
