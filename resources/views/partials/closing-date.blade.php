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

  // ---- classic form posts ----
  $(window).on('submit', function (e) {
    var form = e.target;
    if (!form || form.nodeName !== 'FORM' || e.isDefaultPrevented() || form.getAttribute('data-closing-ok') === '1') { return; }
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }

    var to = target(form.getAttribute('action'));
    if (guarded.indexOf(to.path) === -1) { return; }

    e.preventDefault();
    $('#loader').hide();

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
        if (!r.passwordSet) { swal(r.title, r.message, 'error'); return; }
        askPassword(r.title, r.message).then(function (value) {
          if (value !== null) { check(value); }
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
})(jQuery);
</script>
