{{-- AI Assistant draft (port-era, App\Services\Ai\AiDrafts): fills a classic form the user opened with
     "Review & save" (?ai_draft=). The page controller passes $aiDraftFill to its view (the layout sees it); nothing is saved until the user presses
     the form's own Save, which posts ai_draft so the draft gets linked to the saved document. --}}
@if (! empty($aiDraftFill))
<div id="ejai-draft-banner" style="position:sticky;top:0;z-index:1030;margin:0 0 10px;padding:10px 14px;border-left:4px solid #007bff;background:#e7f1ff;color:#1f2d3d;font-size:14px">
  <b>Filled in by the AI Assistant</b> — check every field, complete what is empty, then press <b>Save</b>. Nothing is saved until you do.
</div>
<script>
  $(function () {
    var d = @json($aiDraftFill);
    var banner = document.getElementById('ejai-draft-banner');
    var wrapper = document.querySelector('.content-wrapper .content');
    if (banner && wrapper) { wrapper.insertBefore(banner, wrapper.firstChild); }

    function ymdToDmy(v) { var p = String(v || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; }
    function whenReady(test, then, tries) {
      tries = tries === undefined ? 50 : tries;
      if (test()) { then(); } else if (tries > 0) { setTimeout(function () { whenReady(test, then, tries - 1); }, 100); }
    }

    if (d.form === 'transaction') {
      var form = $('#saveentertransaction').closest('form');
      $('<input type="hidden" name="ai_draft">').val(d.uuid).appendTo(form);

      if (d.type) { $('#type').val(String(d.type)); }
      if (d.method) { $('#method').val(String(d.method)).trigger('change'); }
      if (d.date) { $('#date').datepicker('setDate', ymdToDmy(d.date)); }
      $('#transactionrefnumber').val(d.transactionrefnumber || '');
      $('#memo').val(d.memo || '');
      if (d.method === 4 || d.method === 6) {
        $('#chequenumber').prop('readonly', false).val(d.chequenumber || '');
        if (d.chequedate) { $('#chequedate').prop('readonly', false).val(ymdToDmy(d.chequedate)); }
      }
      if (d.amount && window.AutoNumeric) { AutoNumeric.getAutoNumericElement('#amount').set(d.amount); }

      var party = $('.party')[0] && $('.party')[0].selectize;
      if (party && d.party !== null && d.party !== undefined) {
        party.setValue(String(d.party));
        // the Federal Tax Authority has no currency of its own: the draft's currency is picked (fta-currency-js)
        if (String(d.party) === '0' && d.currency) { $('#ftacurrency').val(String(d.currency)).trigger('change'); }
        // the page loads the party's currency first, then the bank list may be set
        if (d.bank_account) {
          whenReady(function () { return String($('#currency').val()) === String(d.currency); }, function () {
            var bank = $('.bank_account')[0] && $('.bank_account')[0].selectize;
            if (bank) { bank.setValue(String(d.bank_account)); }
          });
        }
      }
    }
  });
</script>
@endif
