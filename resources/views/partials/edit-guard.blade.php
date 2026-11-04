{{--
  Concurrent edit protection (App\Support\EditGuard) — keeps the presence of the open edit forms
  (<x-edit-guard>) up to date:
  - an edit page pings /ajax/ajaxeditpresence every minute (the answer refreshes the "also open" banner)
    and says goodbye when the tab is closed or left;
  - an edit modal gets its token from ajaxedit (_edit_tokens / _edit_presence) when it is opened, pings
    while it is shown and says goodbye when it is closed.
--}}
<style>
  .edit-guard-banner { position: fixed; top: 64px; right: 16px; z-index: 1060; max-width: 440px; box-shadow: 0 4px 14px rgba(0, 0, 0, .18); }
  @media (max-width: 576px) { .edit-guard-banner { left: 16px; right: 16px; max-width: none; } }
</style>
<script>
(function ($) {
  var url = @json(url('/ajax/ajaxeditpresence'));
  var csrf = $('meta[name="csrf-token"]').attr('content');
  var EVERY = 60000;

  function banner(doc, text) {
    $('[data-edit-guard-banner="' + doc + '"]').each(function () {
      $(this).find('span').text(text || '');
      $(this).toggle(!!text);
    });
  }

  function ping(input) {
    var token = input.value;
    if (!token) { return; }
    $.ajax({ url: url, method: 'post', data: { _token: csrf, token: token }, global: false })
      .done(function (data) { if (data && 'text' in data) { banner(input.getAttribute('data-edit-guard'), data.text); } });
  }

  function leave(input) {
    if (!input.value || !navigator.sendBeacon) { return; }
    var data = new FormData();
    data.append('_token', csrf);
    data.append('token', input.value);
    data.append('leave', '1');
    navigator.sendBeacon(url, data);
  }

  // ---- edit pages ----
  var pages = $('input[data-edit-guard]:not([data-edit-modal])').filter(function () { return !!this.value; }).toArray();
  if (pages.length) {
    setInterval(function () { pages.forEach(ping); }, EVERY);
    window.addEventListener('pagehide', function () { pages.forEach(leave); });
  }

  // ---- edit modals ----
  $(document).ajaxSuccess(function (e, xhr, settings) {
    var data = xhr.responseJSON;
    if (!data || !data._edit_tokens || String(settings.url).indexOf('/ajax/ajaxedit') === -1) { return; }
    $.each(data._edit_tokens, function (doc, token) {
      $('input[data-edit-guard="' + doc + '"][data-edit-modal]').val(token || '');
      banner(doc, (data._edit_presence || {})[doc]);
    });
  });

  // the edit modals' <form> wraps the .modal, so the token sits next to it, not inside
  function modalInputs(modal) {
    return $(modal).add($(modal).closest('form')).find('input[data-edit-modal]');
  }

  $(document).on('shown.bs.modal', '.modal', function () {
    var inputs = modalInputs(this).toArray();
    if (!inputs.length) { return; }
    // the modal is filled by an ajaxedit call that may still be running
    setTimeout(function () { inputs.forEach(ping); }, 1500);
    $(this).data('editGuardTimer', setInterval(function () { inputs.forEach(ping); }, EVERY));
  });

  $(document).on('hidden.bs.modal', '.modal', function () {
    clearInterval($(this).data('editGuardTimer'));
    modalInputs(this).each(function () {
      leave(this);
      banner(this.getAttribute('data-edit-guard'), '');
    });
  });
})(jQuery);
</script>
