{{--
  Edit lock (App\Support\EditGuard) of the edit forms (<x-edit-guard>):
  - opening an edit page saved its record (document, id, user, time); when another user had it open
    the form is read-only (every field and button disabled, the submit blocked — EnsureFreshEdit refuses
    it too) and the user reloads the page to check again. Closing the tab or going to another page
    removes the record;
  - an edit modal saves its record once when it is opened (its token comes from ajaxedit), is
    read-only while another user has it open, and removes the record when it is closed;
  - while a form holds its record it renews it every EditGuard::HEARTBEAT seconds (touch); a record not
    renewed for a while (a crashed browser, a closed laptop) stops locking the document.
--}}
<style>
  .edit-guard-banner { position: fixed; top: 64px; right: 16px; z-index: 1060; max-width: 440px; box-shadow: 0 4px 14px rgba(0, 0, 0, .18); }
  @media (max-width: 576px) { .edit-guard-banner { left: 16px; right: 16px; max-width: none; } }
</style>
<script>
(function ($) {
  var url = @json(url('/ajax/ajaxeditpresence'));
  var csrf = $('meta[name="csrf-token"]').attr('content');

  function banner(doc, text) {
    $('[data-edit-guard-banner="' + doc + '"]').each(function () {
      $(this).find('span').first().text(text || '');
      $(this).toggle(!!text);
    });
  }

  /**
   * read-only: every field and button of the form disabled (a modal's close buttons, links and the
   * banner keep working) and its submit blocked; unlockForm() re-enables only what lockForm() disabled
   */
  function lockForm(form) {
    if (!form) { return; }
    form.setAttribute('data-edit-guard-locked', '1');
    $(form).find('input, select, textarea, button').not('[data-dismiss], [data-edit-guard], .edit-guard-banner *').each(function () {
      if (!this.disabled) { this.disabled = true; $(this).addClass('edit-guard-disabled'); }
    });
    $(form).find('select.edit-guard-disabled').trigger('change.select2');
  }

  function unlockForm(form) {
    if (!form || form.getAttribute('data-edit-guard-locked') !== '1') { return; }
    form.removeAttribute('data-edit-guard-locked');
    $(form).find('.edit-guard-disabled').prop('disabled', false).removeClass('edit-guard-disabled');
  }

  // capture phase: before the page's own submit handlers and the closing-date check
  window.addEventListener('submit', function (e) {
    if (e.target && e.target.getAttribute && e.target.getAttribute('data-edit-guard-locked') === '1') {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);

  function post(input, extra) {
    return $.ajax({ url: url, method: 'post', data: $.extend({ _token: csrf, token: input.value }, extra), global: false });
  }

  /** give the claim back; only this page's claim, so a reload keeps the one the new page made */
  function leave(input) {
    var claim = input.getAttribute('data-edit-claim');
    if (!input.value || !claim || !navigator.sendBeacon) { return; }
    var data = new FormData();
    data.append('_token', csrf);
    data.append('token', input.value);
    data.append('claim', claim);
    data.append('leave', '1');
    navigator.sendBeacon(url, data);
  }

  // ---- edit pages ----
  var pages = $('input[data-edit-guard]:not([data-edit-modal])').filter(function () { return !!this.value; }).toArray();
  pages.forEach(function (input) {
    if (input.getAttribute('data-edit-locked') === '1') {
      lockForm(input.form);
      // again once the page's own ready handlers have set up their fields
      $(window).on('load', function () { lockForm(input.form); });
    }
  });
  if (pages.length) { window.addEventListener('pagehide', function () { pages.forEach(leave); }); }

  // ---- edit modals (their <form> wraps the .modal, so the token sits next to it) ----
  function modalOf(input) { return $(input.form).find('.modal').first(); }

  function claimModal(input) {
    if (!input.value) { return; }
    post(input, {}).done(function (status) {
      input.setAttribute('data-edit-claim', (status && status.claim) || '');
      if (status && status.locked) { lockForm(input.form); } else { unlockForm(input.form); }
      banner(input.getAttribute('data-edit-guard'), status && status.text);
    });
  }

  $(document).ajaxSuccess(function (e, xhr, settings) {
    var data = xhr.responseJSON;
    if (!data || !data._edit_tokens || String(settings.url).indexOf('/ajax/ajaxedit') === -1) { return; }
    $.each(data._edit_tokens, function (doc, token) {
      $('input[data-edit-guard="' + doc + '"][data-edit-modal]').each(function () {
        this.value = token || '';
        // only an edit modal actually open claims the record (ajaxedit also serves the entry pages' lookups)
        if (modalOf(this).hasClass('show')) { claimModal(this); }
      });
    });
  });

  $(document).on('shown.bs.modal', '.modal', function () {
    $(this).closest('form').find('input[data-edit-modal]').each(function () { claimModal(this); });
  });

  $(document).on('hidden.bs.modal', '.modal', function () {
    $(this).closest('form').find('input[data-edit-modal]').each(function () {
      leave(this);
      this.value = '';
      this.setAttribute('data-edit-claim', '');
      unlockForm(this.form);
      banner(this.getAttribute('data-edit-guard'), '');
    });
  });
  window.addEventListener('pagehide', function () { $('input[data-edit-modal]').each(function () { leave(this); }); });

  // ---- heartbeat: every form holding a record (a page, or a modal that is open) renews it ----
  setInterval(function () {
    $('input[data-edit-guard]').each(function () {
      var claim = this.getAttribute('data-edit-claim');
      if (!this.value || !claim || (this.hasAttribute('data-edit-modal') && !modalOf(this).hasClass('show'))) { return; }
      post(this, { touch: 1, claim: claim });
    });
  }, {{ \App\Support\EditGuard::HEARTBEAT * 1000 }});

  // a save / delete refused by the server (EnsureFreshEdit answers 409; a locked record adds the url
  // of the page it is changed from, e.g. the Corporate Tax provision journal)
  $(document).ajaxError(function (e, xhr) {
    var data = xhr.responseJSON;
    if (xhr.status !== 409 || !data || !data.conflict || !window.swal) { return; }
    if (!data.url) { swal({ title: data.title, text: data.message, icon: 'warning' }); return; }
    swal({ title: data.title, text: data.message, icon: 'warning', buttons: { cancel: 'Close', open: { text: 'Open Corporate Tax', value: 'open' } } })
      .then(function (value) { if (value === 'open') { window.location.href = data.url; } });
  });
})(jQuery);
</script>
