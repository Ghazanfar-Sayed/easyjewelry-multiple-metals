{{-- PORT-ERA ADDITION: a create form of App\Support\FormOnceRules posts once (App\Support\FormOnce).
     A second click on Save (or on Next, which clicks Save) used to post the form again and save the
     document twice. On the first submit the form gets a one-time token, which the server
     (EnsureSingleSave) uses to save it only once; the second submit is not sent at all.
     The buttons are disabled only after the submit event: a disabled submit button is left out of
     the post, and the controllers look for its name. --}}
<script>
(function () {
  var guarded = @json(\App\Support\FormOnceRules::paths());
  var base = @json(rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/'));
  var field = @json(\App\Support\FormOnce::FIELD);

  function pathOf(form) {
    if ((form.getAttribute('method') || '').toLowerCase() !== 'post') { return null; }
    var target = form.getAttribute('target');
    if (target && target !== '_self') { return null; }
    var path;
    try { path = new URL(form.getAttribute('action') || window.location.href, window.location.href).pathname; } catch (e) { return null; }
    if (base && path.indexOf(base) === 0) { path = path.substring(base.length); }

    return path.replace(/^\/+|\/+$/g, '');
  }

  function token() {
    var b = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(b);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    var h = Array.prototype.map.call(b, function (x) { return (x + 0x100).toString(16).substring(1); }).join('');

    return h.substring(0, 8) + '-' + h.substring(8, 12) + '-' + h.substring(12, 16) + '-' + h.substring(16, 20) + '-' + h.substring(20);
  }

  function buttons($form) {
    return $form.find(':submit').add($form.is('#formenterbillwholesale, :has(#saveenterbill)') ? $('#nextopenentersubdetails') : $());
  }

  $(document).on('submit', 'form', function (event) {
    var form = this;
    var $form = $(form);
    if (guarded.indexOf(pathOf(form)) < 0) { return; }

    if ($form.data('ejSaving')) {
      event.preventDefault();
      event.stopImmediatePropagation();
      return false;
    }
    $form.data('ejSaving', true);
    if (!form.querySelector('input[name="' + field + '"]')) {
      $('<input type="hidden">').attr('name', field).val(token()).appendTo(form);
    }

    setTimeout(function () {
      var prevented = event.isDefaultPrevented() || (event.originalEvent && event.originalEvent.defaultPrevented);
      // held by the closing-date check (partials/closing-date), which submits the form itself
      if (prevented && !$form.data('ejHeld')) {
        // the page's own checks stopped this submit: it may be submitted again once corrected
        $form.removeData('ejSaving');
        return;
      }
      buttons($form).prop('disabled', true);
    }, 0);
  });

  // the closing-date check ended without a save (password cancelled ...): the buttons work again
  $(document).on('ej:submit-aborted', 'form', function () {
    buttons($(this).removeData('ejSaving')).prop('disabled', false);
  });

  // back to a page the browser kept: the buttons work again; the token stays, so posting the same
  // form once more leads to the document it already saved
  $(window).on('pageshow', function (event) {
    if (event.originalEvent && event.originalEvent.persisted) {
      $('form').each(function () {
        if (guarded.indexOf(pathOf(this)) >= 0) { buttons($(this).removeData('ejSaving')).prop('disabled', false); }
      });
    }
  });
})();
</script>
