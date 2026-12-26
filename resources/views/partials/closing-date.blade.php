{{--
  Closing date (new, App\Support\ClosingDate): a create / edit / delete of a transaction dated on or before
  its branch's closing date needs the closing-date password (every time). EnsureOpenPeriod enforces it on
  the server; this asks for the password first so nothing typed is lost:
  - forms posting to a ClosingDateRules::FORMS path are checked with /ajax/ajaxclosingcheck before they
    are submitted (bound on window, so the page's own submit handlers / validation run first);
  - an ajax writer (ajaxdelete ...) that answers 423 is re-sent with the password, so its success
    callback (location.reload() ...) still runs.
--}}
<script>
(function ($) {
  var guarded = @json(\App\Support\ClosingDateRules::formPaths());
  var base = @json(rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/'));
  var checkUrl = @json(url('/ajax/ajaxclosingcheck'));

  /** where a form posts: path relative to the app (as in ClosingDateRules) + query string */
  function target(url) {
    var a = document.createElement('a');
    a.href = url || window.location.href;
    var path = ('/' + a.pathname.replace(/^\/+/, '')).replace(/\.php$/, '');
    if (base && path.indexOf(base + '/') === 0) { path = path.substr(base.length); }
    return { path: path.replace(/^\/+|\/+$/g, ''), query: a.search.replace(/^\?/, '') };
  }

  /** SweetAlert password prompt; resolves the password, or null when cancelled */
  function askPassword(title, message) {
    return swal({
      title: title || 'Closed period !',
      text: message,
      icon: 'warning',
      content: { element: 'input', attributes: { type: 'password', placeholder: 'Closing-date password', autocomplete: 'off' } },
      buttons: ['Cancel', 'Unlock'],
      dangerMode: true,
      closeOnClickOutside: false,
    }).then(function (value) {
      return (value === null || value === false || value === true || value === '') ? null : String(value);
    });
  }

  /**
   * AutoNumeric drops its thousands separators on the form's `submit` event (unformatOnSubmit),
   * but the submit below is programmatic and fires no such event — and while the check was in
   * flight the page's own timers (totalcalc() runs every 500 ms) will have re-formatted the
   * totals block. Without this the server would read "30,000.00" and store 30.
   */
  function unformatNumericFields(form) {
    if (!window.AutoNumeric) { return; }
    $(form).find('input').each(function () {
      var element = AutoNumeric.getAutoNumericElement(this);
      if (element && element.settings && element.settings.unformatOnSubmit) {
        this.value = (element.rawValue === null || typeof element.rawValue === 'undefined') ? '' : element.rawValue;
      }
    });
  }

  // ---- classic form posts ----
  $(window).on('submit', function (e) {
    var form = e.target;
    if (!form || form.nodeName !== 'FORM' || e.isDefaultPrevented() || form.getAttribute('data-closing-ok') === '1') { return; }
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }

    var to = target(form.getAttribute('action'));
    if (guarded.indexOf(to.path) === -1) { return; }

    e.preventDefault();
    $('#loader').hide();
    // held, not stopped: partials/single-save keeps Save disabled while the check runs
    $(form).data('ejHeld', true);

    /** the check ended without a save: the form may be submitted again */
    function abort() {
      $(form).removeData('ejHeld').trigger('ej:submit-aborted');
    }

    var submitter = (e.originalEvent && e.originalEvent.submitter) || null;
    var fields = $(form).serializeArray().filter(function (f) { return f.name !== 'closing_password'; });
    if (submitter && submitter.name) { fields.push({ name: submitter.name, value: submitter.value }); }
    fields.push({ name: '_path', value: to.path }, { name: '_query', value: to.query });

    function submit(password) {
      $(form).find('input[name="closing_password"]').remove();
      if (password !== null) { $('<input type="hidden" name="closing_password">').val(password).appendTo(form); }
      // the save button decides what the controller does ($request->has('savexxx'))
      if (submitter && submitter.name) { $('<input type="hidden">').attr('name', submitter.name).val(submitter.value).appendTo(form); }
      form.setAttribute('data-closing-ok', '1');
      $('#loader').show();
      unformatNumericFields(form);
      HTMLFormElement.prototype.submit.call(form);
    }

    function check(password) {
      $.ajax({
        url: checkUrl,
        method: 'post',
        dataType: 'json',
        data: password === null ? fields : fields.concat([{ name: 'closing_password', value: password }]),
      }).done(function (r) {
        if (!r.locked || r.ok) { submit(password); return; }
        if (!r.passwordSet) { swal(r.title, r.message, 'error'); abort(); return; }
        askPassword(r.title, r.message).then(function (value) {
          if (value !== null) { check(value); } else { abort(); }
        });
      }).fail(function () {
        submit(null); // the server (EnsureOpenPeriod) still refuses a closed period
      });
    }

    check(null);
  });

  // ---- ajax writers answering 423 (ajaxdelete ...) ----
  $.ajaxPrefilter(function (options, originalOptions, jqXHR) {
    jqXHR.ejClosingOptions = $.extend({ url: options.url, type: options.type }, originalOptions);
  });

  $(document).ajaxError(function (event, jqXHR) {
    var r = jqXHR.responseJSON;
    if (jqXHR.status !== 423 || !r || !r.closing || !jqXHR.ejClosingOptions) { return; }
    if (!r.passwordSet) { swal(r.title, r.message, 'error'); return; }

    askPassword(r.title, r.message).then(function (value) {
      if (value === null) { return; }
      var options = $.extend({}, jqXHR.ejClosingOptions);
      if (typeof options.data === 'string') {
        options.data = options.data.replace(/(^|&)closing_password=[^&]*/g, '') + '&closing_password=' + encodeURIComponent(value);
      } else if ($.isArray(options.data)) {
        options.data = options.data.filter(function (f) { return f.name !== 'closing_password'; }).concat([{ name: 'closing_password', value: value }]);
      } else {
        options.data = $.extend({}, options.data, { closing_password: value });
      }
      $.ajax(options);
    });
  });

  /**
   * Delete a transaction from a list page: asks for the reason (required), which ajaxdelete keeps in the
   * audit log and in the register of voided and deleted transactions. options: title, text, button, and
   * done, what follows the delete (default: the page reloads).
   */
  window.ejDelete = function (type, id, noun, options) {
    ejReasonPost(type, id, noun, $.extend({
      url: @json(url('/ajax/ajaxdelete')),
      title: 'Delete this ' + noun + '?',
      text: 'Once deleted, you will not be able to recover it.',
      button: 'Delete', failed: 'Not deleted !',
      placeholder: 'Reason for deleting', missing: 'Enter the reason for deleting it.',
    }, options || {}));
  };

  /**
   * FTA plan F16: delete an invoice, return or bill from a list page — asks for the reason, which
   * ajaxdelete keeps in the register of voided and deleted transactions with the number. A closed period still
   * answers 423 above; a filed VAT period cannot be opened.
   */
  window.ejVoidDelete = function (type, id, noun) {
    ejReasonPost(type, id, noun, {
      url: @json(url('/ajax/ajaxdelete')),
      title: 'Delete this ' + noun + '?',
      text: 'It is removed; its number is kept in the register of voided and deleted transactions with the reason. To keep it under its number with every amount at zero, use Void instead.',
      button: 'Delete', failed: 'Not deleted !',
      placeholder: 'Reason for deleting', missing: 'Enter the reason for deleting it.',
    });
  };

  /**
   * FTA plan R1.6: Void (QuickBooks) — the document stays under its number with every amount at zero,
   * marked VOID with the reason; its stock and payments are undone (ajaxvoid).
   */
  window.ejVoid = function (type, id, noun) {
    ejReasonPost(type, id, noun, {
      url: @json(url('/ajax/ajaxvoid')),
      title: 'Void this ' + noun + '?',
      text: 'It stays under its number, marked VOID, with every amount at zero; its stock and payments are undone. This cannot be reversed.',
      button: 'Void', failed: 'Not voided !',
      placeholder: 'Reason for voiding', missing: 'Enter the reason for voiding it.',
    });
  };

  function ejReasonPost(type, id, noun, o) {
    swal({
      title: o.title,
      text: o.text,
      icon: 'warning',
      content: { element: 'input', attributes: { placeholder: o.placeholder, maxlength: 255, autocomplete: 'off' } },
      buttons: ['Cancel', o.button],
      dangerMode: true,
      closeOnClickOutside: false,
    }).then(function (value) {
      if (value === null || value === false) { return; }
      var reason = String(value === true ? '' : value).trim();
      if (reason === '') { swal(o.failed, o.missing, 'error'); return; }
      $.ajax({
        url: o.url,
        type: 'post',
        data: { id: id, type: type, void_reason: reason },
        success: function () { if (o.done) { o.done(); } else { location.reload(); } },
        error: function (jqXHR) {
          var r = jqXHR.responseJSON || {};
          // the closed-period handler above, or partials/edit-guard, shows it
          if (jqXHR.status === 423 || (jqXHR.status === 409 && r.conflict)) { return; }
          swal(r.title || o.failed, r.message || 'The ' + noun + ' could not be changed.', 'error');
        },
      });
    });
  }
})(jQuery);
</script>
