{{--
  Gold ledger (port-era, README "Gold ledger"): once the ledger is live, a document it refuses is not
  saved. Forms come back with a SweetAlert (partials/swal); an ajax writer (ajaxdelete ...) answers
  422 {ledger: true, title, message} (bootstrap/app.php), shown here — its success callback
  (location.reload() ...) does not run, so the list stays as it was.
--}}
<script>
(function ($) {
  $(document).ajaxError(function (event, jqXHR) {
    if (jqXHR.status !== 422) { return; }
    var r = jqXHR.responseJSON;
    if (!r && jqXHR.responseText) {
      try { r = JSON.parse(jqXHR.responseText); } catch (e) { r = null; }
    }
    if (!r || !r.ledger) { return; }
    $('#loader').hide();
    swal(r.title || 'Not saved', r.message || '', 'error');
  });
})(jQuery);
</script>
