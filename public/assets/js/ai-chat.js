/*
 * AI Assistant chat (resources/views/ai/partials/chat.blade.php) — classic page and Filament page.
 * Talks to App\Http\Controllers\Ai\AiChatController; POST /ai/chat answers as server-sent events:
 * conversation · status · delta · retract · report · draft · reminder · usage · error · done. A supplier's invoice
 * (PDF / photo) is uploaded when picked (POST /ai/files) and sent with the next question by id.
 */
(function () {
  'use strict';

  var root = document.getElementById('ejai');
  if (!root || root.dataset.bound) { return; }
  root.dataset.bound = '1';

  var base = root.dataset.base.replace(/\/$/, '');
  var csrf = root.dataset.csrf;
  var list = root.querySelector('.ejai-list');
  var log = root.querySelector('.ejai-log');
  var empty = root.querySelector('.ejai-empty');
  var form = root.querySelector('.ejai-input');
  var input = form.querySelector('textarea');
  var send = form.querySelector('.ejai-send');
  var title = root.querySelector('.ejai-title');
  var budget = root.querySelector('.ejai-budget');
  var footCost = root.querySelector('.ejai-foot-cost');
  var ready = root.dataset.ready === '1';
  // the pop-up's bar already says "AI Assistant", so its chat header names the chat instead
  var defaultTitle = root.classList.contains('compact') ? 'New chat' : 'AI Assistant';

  var fileInput = form.querySelector('.ejai-file-input');
  var filesBox = root.querySelector('.ejai-files');

  // files picked for the next question: { key, name, size, status: uploading | ready | error, uuid, url, error }
  var state = { conversation: null, busy: false, turnsWarning: 20, conversations: [], files: [], pendingBill: false };

  function money(v, digits) {
    v = Number(v || 0);
    return '$' + v.toFixed(digits === undefined ? (v < 0.1 ? 4 : 2) : digits);
  }

  function esc(s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function markdown(text) {
    if (window.marked && window.DOMPurify) {
      return window.DOMPurify.sanitize(window.marked.parse(text || '', { breaks: true }));
    }
    return '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>';
  }

  function api(path, options) {
    options = options || {};
    options.headers = Object.assign({ 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, options.headers || {});
    options.credentials = 'same-origin';
    return fetch(base + path, options).then(function (r) {
      if (!r.ok) { throw new Error('HTTP ' + r.status); }
      return r.json();
    });
  }

  function post(path, body) {
    return api(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
  }

  // ---------------------------------------------------------------- budget + list

  function showBudget(b) {
    if (!b) { return; }
    var parts = [];
    var bar = function (spent, cap) {
      var pct = cap > 0 ? Math.min(100, Math.round(100 * spent / cap)) : 0;
      return cap > 0 ? '<span class="bar"><span style="width:' + pct + '%"></span></span>' : ' ';
    };
    parts.push('You ' + money(b.user_month) + (b.user_cap > 0 ? bar(b.user_month, b.user_cap) + 'of ' + money(b.user_cap, 2) : ''));
    parts.push('Company ' + money(b.company_month) + (b.company_cap > 0 ? bar(b.company_month, b.company_cap) + 'of ' + money(b.company_cap, 2) : ''));
    budget.innerHTML = 'This month: ' + parts.join(' · ');
    budget.classList.toggle('warn', !!b.warn);
  }

  function renderList() {
    list.innerHTML = '';
    state.conversations.forEach(function (c) {
      var li = document.createElement('li');
      if (state.conversation === c.id) { li.className = 'active'; }
      li.innerHTML = '<a href="#" data-id="' + c.id + '"><span class="t">' + esc(c.title) + '</span><span class="c">' +
        esc((c.updated_at || '').slice(0, 16)) + ' · ' + money(c.total_cost) + '</span></a>' +
        '<button type="button" class="x" data-delete="' + c.id + '" title="Delete this chat" aria-label="Delete this chat">✕</button>';
      list.appendChild(li);
    });
  }

  function loadList() {
    return api('/ai/conversations').then(function (data) {
      state.conversations = data.conversations || [];
      state.turnsWarning = data.turns_warning || 20;
      showBudget(data.budget);
      renderList();
    }).catch(function () {});
  }

  // ---------------------------------------------------------------- messages

  function clearLog() {
    log.innerHTML = '';
    log.appendChild(empty);
    empty.style.display = '';
  }

  function scroll() {
    log.scrollTop = log.scrollHeight;
  }

  function addUser(text, files) {
    empty.style.display = 'none';
    var div = document.createElement('div');
    div.className = 'ejai-msg user';
    div.textContent = text;
    if (files && files.length) {
      var box = document.createElement('div');
      box.className = 'ejai-msg-files';
      box.innerHTML = files.map(function (f) {
        return f.url
          ? '<a href="' + esc(f.url) + '" target="_blank" rel="noopener">📎 ' + esc(f.name) + '</a>'
          : '<span title="No longer kept on the server">📎 ' + esc(f.name) + '</span>';
      }).join('');
      div.appendChild(box);
    }
    log.appendChild(div);
    scroll();
  }

  function addBot() {
    empty.style.display = 'none';
    var div = document.createElement('div');
    div.className = 'ejai-msg bot';
    div.innerHTML = '<div class="ejai-statuses"></div><div class="ejai-body"></div><div class="ejai-reports"></div><div class="ejai-errors"></div><div class="ejai-cost"></div>';
    log.appendChild(div);
    scroll();
    return {
      el: div,
      text: '',
      pending: false,
      status: function (t) {
        var box = div.querySelector('.ejai-statuses');
        Array.prototype.forEach.call(box.children, function (s) { s.classList.add('done'); });
        var s = document.createElement('div');
        s.className = 'ejai-status';
        s.textContent = t;
        box.appendChild(s);
        scroll();
      },
      finishStatus: function () {
        Array.prototype.forEach.call(div.querySelectorAll('.ejai-status'), function (s) { s.classList.add('done'); });
      },
      delta: function (t) {
        var self = this;
        self.text += t;
        if (self.pending) { return; }
        self.pending = true;
        window.requestAnimationFrame(function () {
          self.pending = false;
          div.querySelector('.ejai-body').innerHTML = markdown(self.text);
          scroll();
        });
      },
      setText: function (t) {
        this.text = t || '';
        div.querySelector('.ejai-body').innerHTML = markdown(this.text);
      },
      // the server takes back what the model wrote on its way to a tool call (a working note)
      retract: function (t) {
        if (t && this.text.slice(-t.length) === t) {
          this.setText(this.text.slice(0, this.text.length - t.length));
        }
      },
      report: function (r) {
        var card = document.createElement('div');
        card.className = 'ejai-report';
        var url = base + '/ai/reports/' + encodeURIComponent(r.uuid);
        card.innerHTML = '<div class="rt">' + esc(r.title) + '<small>' + Number(r.rows || 0).toLocaleString() + ' rows</small></div>' +
          '<a class="p" target="_blank" rel="noopener" href="' + url + '">Print / PDF</a>' +
          '<a href="' + url + '/csv">CSV</a><a href="' + url + '/xlsx">Excel</a>';
        div.querySelector('.ejai-reports').appendChild(card);
        scroll();
      },
      // a transaction the assistant prepared: the user opens the real form, checks it and saves it there
      draft: function (d) {
        var card = document.createElement('div');
        card.className = 'ejai-draft ejai-draft-' + d.status;
        card.dataset.draft = d.uuid;
        renderDraft(card, d);
        div.querySelector('.ejai-reports').appendChild(card);
        scroll();
      },
      // a reminder the assistant added (not money, so added at once; Undo while nobody changed it)
      reminder: function (r) {
        var card = document.createElement('div');
        card.dataset.reminder = String(r.id);
        renderReminder(card, r);
        div.querySelector('.ejai-reports').appendChild(card);
        scroll();
      },
      error: function (t) {
        var e = document.createElement('div');
        e.className = 'ejai-error';
        e.textContent = t;
        div.querySelector('.ejai-errors').appendChild(e);
        scroll();
      },
      cost: function (v) {
        div.querySelector('.ejai-cost').textContent = v > 0 ? 'Cost of this answer: ' + money(v) : '';
      }
    };
  }

  var draftStates = {
    pending: 'Not saved yet',
    opened: 'Opened, not saved yet',
    saved: 'Saved',
    discarded: 'Discarded',
    expired: 'Expired'
  };

  function renderDraft(card, d) {
    var open = d.status === 'pending' || d.status === 'opened';
    var url = (d.urls || {})[root.dataset.ui === 'filament' ? 'filament' : 'classic'];
    card.className = 'ejai-draft ejai-draft-' + d.status;
    card.innerHTML =
      '<div class="dt"><span class="dk">Draft · ' + esc(d.label) + '</span>' + esc(d.summary) +
      '<small>' + esc(d.status === 'saved' && d.document ? 'Saved as ' + d.document : draftStates[d.status] || d.status) + '</small></div>' +
      (open ? '<a class="p" href="' + esc(url) + '">Review &amp; save</a><button type="button" data-discard="' + esc(d.uuid) + '">Discard</button>' : '');
  }

  var reminderStates = {
    set: 'Everyone sees it in the top bar until that day',
    changed: 'Changed since in Reminders',
    undone: 'Undone',
    deleted: 'Deleted in Reminders'
  };

  function renderReminder(card, r) {
    var url = (r.urls || {})[root.dataset.ui === 'filament' ? 'filament' : 'classic'];
    card.className = 'ejai-draft ejai-reminder ejai-reminder-' + r.status;
    card.innerHTML =
      '<div class="dt"><span class="dk">Reminder · ' + esc(r.label) + '</span>' + esc(r.memo) +
      '<small>' + esc(reminderStates[r.status] || r.status) + '</small></div>' +
      (r.undo ? '<button type="button" data-undo-reminder="' + Number(r.id) + '">Undo</button>' : '') +
      (r.status !== 'undone' && url ? '<a href="' + esc(url) + '">Open reminders</a>' : '');
  }

  function open(id) {
    if (state.busy) { return; }
    state.conversation = id;
    root.classList.remove('side-open');
    renderList();
    clearLog();
    api('/ai/conversations/' + id).then(function (data) {
      title.textContent = data.conversation.title || defaultTitle;
      (data.turns || []).forEach(function (turn) {
        addUser(turn.question, turn.files);
        var bot = addBot();
        bot.setText(turn.answer);
        (turn.reports || []).forEach(bot.report);
        (turn.drafts || []).forEach(bot.draft);
        (turn.reminders || []).forEach(bot.reminder);
        bot.cost(turn.cost);
      });
      scroll();
    }).catch(function () {
      title.textContent = defaultTitle;
    });
  }

  function newChat() {
    if (state.busy) { return; }
    state.conversation = null;
    title.textContent = defaultTitle;
    root.classList.remove('side-open');
    renderList();
    clearLog();
    input.focus();
  }

  // ---------------------------------------------------------------- ask (server-sent events over fetch)

  function ask(text) {
    text = (text || '').trim();
    if (state.files.some(function (f) { return f.status === 'uploading'; })) {
      flashFiles('Wait until the file has been uploaded.');
      return;
    }
    var files = state.files.filter(function (f) { return f.status === 'ready'; });
    if ((!text && !files.length) || state.busy || !ready) { return; }

    var current = state.conversations.filter(function (c) { return c.id === state.conversation; })[0];
    if (current && current.turns >= state.turnsWarning) {
      if (!window.confirm('This chat is long, so every new question re-reads all of it and costs more. Start a new chat instead?\n\nOK = new chat, Cancel = continue here')) {
        // continue in this chat
      } else {
        newChat();
      }
    }

    state.busy = true;
    send.disabled = true;
    input.value = '';
    autosize();
    addUser(text || (files.length === 1 ? 'Read this file' : 'Read these files'), files);
    state.files = [];
    renderFiles();
    var bot = addBot();
    bot.status(files.length ? 'Reading the attached file…' : 'Thinking…');
    var turnCost = 0;

    fetch(base + '/ai/chat', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'text/event-stream', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ message: text, conversation_id: state.conversation, files: files.map(function (f) { return f.uuid; }) })
    }).then(function (response) {
      var type = response.headers.get('Content-Type') || '';
      if (type.indexOf('text/event-stream') === -1) {
        return response.json().then(function (data) {
          bot.finishStatus();
          bot.error(data.error || ('The request failed (HTTP ' + response.status + ').'));
        }, function () {
          bot.finishStatus();
          bot.error('The request failed (HTTP ' + response.status + ').');
        });
      }

      var reader = response.body.getReader();
      var decoder = new TextDecoder();
      var buffer = '';

      function handle(event, data) {
        if (event === 'conversation') {
          if (state.conversation !== data.id) {
            state.conversation = data.id;
          }
        } else if (event === 'status') {
          bot.status(data.text);
        } else if (event === 'delta') {
          bot.delta(data.text);
        } else if (event === 'retract') {
          bot.retract(data.text);
        } else if (event === 'report') {
          bot.report(data);
        } else if (event === 'draft') {
          bot.draft(data);
        } else if (event === 'reminder') {
          bot.reminder(data);
        } else if (event === 'usage') {
          turnCost = data.turn_cost;
          bot.cost(turnCost);
        } else if (event === 'error') {
          bot.error(data.text);
        } else if (event === 'done') {
          bot.finishStatus();
          bot.cost(data.turn_cost);
          showBudget(data.budget);
          footCost.textContent = 'Last answer: ' + money(data.turn_cost);
        }
      }

      function pump() {
        return reader.read().then(function (chunk) {
          if (chunk.done) { return; }
          buffer += decoder.decode(chunk.value, { stream: true });
          var parts = buffer.split('\n\n');
          buffer = parts.pop();
          parts.forEach(function (part) {
            var event = 'message';
            var data = '';
            part.split('\n').forEach(function (line) {
              if (line.indexOf('event: ') === 0) { event = line.slice(7).trim(); }
              else if (line.indexOf('data: ') === 0) { data += line.slice(6); }
            });
            if (data) {
              try { handle(event, JSON.parse(data)); } catch (e) { /* ignore a broken event */ }
            }
          });
          return pump();
        });
      }

      return pump();
    }).catch(function () {
      bot.error('The connection to the assistant was lost. Your question may still be answered: reopen the chat in a moment.');
    }).then(function () {
      bot.finishStatus();
      state.busy = false;
      send.disabled = !ready;
      loadList();
      input.focus();
    });
  }

  function autosize() {
    input.style.height = 'auto';
    input.style.height = Math.min(180, input.scrollHeight) + 'px';
  }

  // ---------------------------------------------------------------- attached files
  // A supplier's invoice (PDF or photo) for the assistant to read: uploaded when picked (POST /ai/files),
  // sent with the next question by id. Photos are reduced here first: smaller uploads, fewer tokens,
  // still sharp enough to read the figures.

  var MAX_SIDE = 2400;
  var maxBytes = Number(fileInput && fileInput.dataset.maxMb || 10) * 1024 * 1024;
  var maxFiles = Number(fileInput && fileInput.dataset.maxFiles || 4);
  var fileKey = 0;

  function flashFiles(text) {
    renderFiles(text);
  }

  function renderFiles(message) {
    if (!filesBox) { return; }
    filesBox.innerHTML = state.files.map(function (f) {
      var note = f.status === 'uploading' ? 'uploading…' : f.status === 'error' ? f.error : (f.size / 1024 / 1024).toFixed(1) + ' MB';
      return '<span class="ejai-file ' + f.status + '">📎 <span class="n">' + esc(f.name) + '</span><small>' + esc(note) + '</small>' +
        '<button type="button" data-unattach="' + f.key + '" aria-label="Remove ' + esc(f.name) + '">✕</button></span>';
    }).join('') + (message ? '<span class="ejai-file-msg">' + esc(message) + '</span>' : '');
    filesBox.hidden = !state.files.length && !message;
  }

  /** A photo larger than MAX_SIDE (or than 1.5 MB) as a JPEG of at most MAX_SIDE px on its long side. */
  function shrink(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { return Promise.resolve(file); }
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var side = Math.max(img.naturalWidth, img.naturalHeight);
        if (side <= MAX_SIDE && file.size <= 1.5 * 1024 * 1024) { URL.revokeObjectURL(url); resolve(file); return; }
        var scale = Math.min(1, MAX_SIDE / side);
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(img.naturalWidth * scale);
        canvas.height = Math.round(img.naturalHeight * scale);
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff'; // a transparent PNG would turn black as a JPEG
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        URL.revokeObjectURL(url);
        canvas.toBlob(function (blob) {
          resolve(blob ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file);
        }, 'image/jpeg', 0.88);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  function upload(entry, file) {
    var data = new FormData();
    data.append('file', file);
    return fetch(base + '/ai/files', {
      method: 'POST', credentials: 'same-origin', body: data,
      headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().catch(function () { return { error: r.status === 413 ? 'The file is too large for the server.' : 'Upload failed (HTTP ' + r.status + ').' }; });
    }).then(function (json) {
      if (json.file) {
        entry.status = 'ready'; entry.uuid = json.file.uuid; entry.url = json.file.url; entry.size = json.file.size; entry.name = json.file.name;
      } else {
        entry.status = 'error'; entry.error = json.error || 'Upload failed.';
      }
    }, function () {
      entry.status = 'error'; entry.error = 'Upload failed: check the connection.';
    });
  }

  function addFiles(list) {
    if (!ready || !list || !list.length) { return; }
    var jobs = [];
    Array.prototype.forEach.call(list, function (file) {
      if (state.files.length >= maxFiles) { flashFiles('At most ' + maxFiles + ' files per question.'); return; }
      if (!/^(application\/pdf|image\/(jpeg|png|webp))$/.test(file.type)) { flashFiles(file.name + ': attach a PDF or a photo (JPG, PNG).'); return; }
      var entry = { key: ++fileKey, name: file.name, size: file.size, status: 'uploading' };
      state.files.push(entry);
      jobs.push(shrink(file).then(function (small) {
        if (small.size > maxBytes) {
          entry.status = 'error'; entry.error = 'larger than ' + (maxBytes / 1024 / 1024) + ' MB';
          return null;
        }
        return upload(entry, small);
      }).then(function () { renderFiles(); }));
    });
    renderFiles();
    Promise.all(jobs).then(function () {
      var waiting = state.files.some(function (f) { return f.status === 'uploading'; });
      if (state.pendingBill && !waiting && state.files.some(function (f) { return f.status === 'ready'; })) {
        var prompt = state.pendingBill;
        state.pendingBill = false;
        ask(prompt);
      }
    });
  }

  var BILL_PROMPT = 'Read the attached supplier\'s invoice and prepare a purchase bill from it.';

  // ---------------------------------------------------------------- "/" commands
  // Built-in: /go /new /report /usage /help; the company's own come from Settings (AiCommands).
  // They run here in the browser; only a prompt command (and /report) asks the assistant.

  var ui = root.dataset.ui === 'filament' ? 'filament' : 'classic';
  var palette = document.createElement('div');
  palette.className = 'ejai-palette';
  palette.setAttribute('role', 'listbox');
  palette.hidden = true;
  form.parentNode.insertBefore(palette, form);
  var items = [];
  var active = 0;
  var goTimer = null;

  function loadCommands() {
    return api('/ai/commands').then(function (data) { state.commands = data.commands || []; }).catch(function () {});
  }

  function parseCommand(text) {
    var m = /^\/([a-z0-9-]*)(?:\s+([\s\S]*))?$/i.exec(text.trim());
    return m ? { name: m[1].toLowerCase(), rest: (m[2] || '').trim(), spaced: /^\/\S*\s/.test(text) } : null;
  }

  function showPalette(list) {
    items = list;
    active = 0;
    if (!list.length) { palette.hidden = true; return; }
    palette.innerHTML = list.map(function (it, i) {
      return '<div class="ejai-pal-item' + (i === 0 ? ' active' : '') + '" role="option" data-pal="' + i + '">' +
        '<span class="k">' + esc(it.label) + '</span><span class="d">' + esc(it.detail || '') + '</span></div>';
    }).join('');
    palette.hidden = false;
  }

  function hidePalette() {
    palette.hidden = true;
    items = [];
  }

  function moveActive(step) {
    if (!items.length) { return; }
    active = (active + step + items.length) % items.length;
    Array.prototype.forEach.call(palette.children, function (el, i) { el.classList.toggle('active', i === active); });
    palette.children[active].scrollIntoView({ block: 'nearest' });
  }

  function findPages(q) {
    return api('/ai/go?ui=' + ui + '&q=' + encodeURIComponent(q));
  }

  function updatePalette() {
    var text = input.value;
    var cmd = text.charAt(0) === '/' ? parseCommand(text) : null;
    if (!cmd) { hidePalette(); return; }

    if (!cmd.spaced) {
      var list = (state.commands || []).filter(function (c) { return c.name.indexOf(cmd.name) === 0; })
        .map(function (c) { return { kind: 'command', label: c.hint, detail: c.description, command: c }; });
      showPalette(list);
      return;
    }
    if (cmd.name === 'go' && cmd.rest.length >= 2) {
      clearTimeout(goTimer);
      goTimer = setTimeout(function () {
        findPages(cmd.rest).then(function (data) {
          if (input.value.trim().indexOf('/go') !== 0) { return; }
          showPalette((data.pages || []).map(function (p) {
            return { kind: 'page', label: p.title, detail: p.menu, page: p, query: cmd.rest };
          }));
        }).catch(function () {});
      }, 180);
      return;
    }
    hidePalette();
  }

  function pick(item) {
    hidePalette();
    if (item.kind === 'page') {
      input.value = '';
      autosize();
      openPage(item.page, item.query);
      return;
    }
    var c = item.command;
    var needsText = /</.test(c.hint);
    if (needsText) {
      input.value = '/' + c.name + ' ';
      input.focus();
      updatePalette();
    } else {
      input.value = '';
      runCommand('/' + c.name);
    }
  }

  /** Open a page found by /go (or a link command); a classic sidebar form opens as its pop-up. */
  function openPage(page, query) {
    var target = page.modal ? 'modal:' + page.modal : page.url;
    // recorded in the audit trail before leaving the page
    fetch(base + '/ai/go?pick=' + encodeURIComponent(target) + '&ui=' + ui + '&q=' + encodeURIComponent(query || ''),
      { credentials: 'same-origin', keepalive: true, headers: { 'Accept': 'application/json' } }).catch(function () {});

    if (page.modal) {
      if (window.jQuery && document.getElementById(page.modal)) {
        root.dispatchEvent(new CustomEvent('ejai:close'));
        window.jQuery('#' + page.modal).modal('show');
      } else {
        localMessage('The form "' + page.title + '" opens from the sidebar of the classic screens: ' + page.menu + '.');
      }
      return;
    }
    window.location.href = page.url;
  }

  function localMessage(markdownText, choices) {
    empty.style.display = 'none';
    var bot = addBot();
    bot.setText(markdownText);
    if (choices && choices.length) {
      var box = bot.el.querySelector('.ejai-reports');
      choices.forEach(function (p, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ejai-choice';
        b.dataset.choice = String(i);
        b.innerHTML = '<b>' + esc(p.title) + '</b><small>' + esc(p.menu) + '</small>';
        b.addEventListener('click', function () { openPage(p, p.query); });
        box.appendChild(b);
      });
    }
    scroll();
  }

  function fill(template, text) {
    if (template.indexOf('{input}') !== -1) { return template.split('{input}').join(text); }
    return text ? template + '\n\n' + text : template;
  }

  function runCommand(text) {
    var cmd = parseCommand(text);
    if (!cmd) { return; }
    input.value = '';
    autosize();

    if (cmd.name === 'go') {
      if (!cmd.rest) { localMessage('Type the page after **/go**, e.g. `/go create invoice`, `/go purchase`, `/go party balances`.'); return; }
      findPages(cmd.rest).then(function (data) {
        var pages = (data.pages || []).map(function (p) { p.query = cmd.rest; return p; });
        if (!pages.length) {
          localMessage('No page you may open matches **' + esc(cmd.rest) + '**. Try other words, or ask the assistant how to do it.');
        } else if (data.direct) {
          openPage(pages[0], cmd.rest);
        } else {
          localMessage('Which page do you mean?', pages);
        }
      }).catch(function () { localMessage('The page list could not be loaded. Try again.'); });
      return;
    }
    if (cmd.name === 'new') { newChat(); return; }
    if (cmd.name === 'bill') {
      var prompt = BILL_PROMPT + (cmd.rest ? '\n\n' + cmd.rest : '');
      if (state.files.some(function (f) { return f.status === 'uploading'; })) {
        state.pendingBill = prompt; // sent once the upload finishes
      } else if (state.files.some(function (f) { return f.status === 'ready'; })) {
        ask(prompt);
      } else {
        // pick the invoice; the question goes as soon as it is uploaded
        state.pendingBill = prompt;
        if (fileInput) { fileInput.click(); }
      }
      return;
    }
    if (cmd.name === 'usage' && root.dataset.usageUrl) { window.location.href = root.dataset.usageUrl; return; }
    if (cmd.name === 'report') {
      if (!cmd.rest) { localMessage('Say what the report should show, e.g. `/report sales per customer this month`.'); return; }
      ask('Make a printable report: ' + cmd.rest);
      return;
    }
    if (cmd.name === 'help' || cmd.name === '') {
      localMessage('**Commands**\n\n' + (state.commands || []).map(function (c) {
        return '- `' + c.hint + '` — ' + c.description;
      }).join('\n') + '\n\nTyping **/** shows them as you type. Anything else is a question for the assistant.');
      return;
    }

    var custom = (state.commands || []).filter(function (c) { return c.name === cmd.name && c.type !== 'builtin'; })[0];
    if (!custom) { localMessage('Unknown command **/' + esc(cmd.name) + '**. Type `/help` for the list.'); return; }
    if (custom.type === 'link') {
      openPage({ title: '/' + custom.name, url: base + custom.template, modal: '' }, '/' + custom.name);
      return;
    }
    ask(fill(custom.template, cmd.rest));
  }

  function submit(text) {
    if (text.trim().charAt(0) === '/') { runCommand(text); } else { ask(text); }
  }

  // ---------------------------------------------------------------- events

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    submit(input.value);
  });

  input.addEventListener('keydown', function (e) {
    if (!palette.hidden && items.length) {
      if (e.key === 'ArrowDown') { e.preventDefault(); moveActive(1); return; }
      if (e.key === 'ArrowUp') { e.preventDefault(); moveActive(-1); return; }
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); hidePalette(); return; }
      if ((e.key === 'Enter' && !e.shiftKey) || e.key === 'Tab') {
        var it = items[active];
        // a command already typed out in full with its text runs as typed
        var typed = parseCommand(input.value);
        if (!(e.key === 'Enter' && it.kind === 'command' && typed && typed.spaced)) {
          e.preventDefault();
          pick(it);
          return;
        }
      }
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      hidePalette();
      submit(input.value);
    }
  });
  input.addEventListener('input', function () {
    autosize();
    updatePalette();
  });
  input.addEventListener('blur', function () { setTimeout(hidePalette, 150); });
  palette.addEventListener('mousedown', function (e) {
    var el = e.target.closest('[data-pal]');
    if (el) { e.preventDefault(); pick(items[Number(el.dataset.pal)]); }
  });

  if (fileInput) {
    fileInput.addEventListener('change', function () {
      addFiles(fileInput.files);
      fileInput.value = '';
      input.focus();
    });
    // a file dropped on the chat, or a screenshot pasted into the box
    root.addEventListener('dragover', function (e) {
      if (ready && e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1) {
        e.preventDefault();
        root.classList.add('dropping');
      }
    });
    root.addEventListener('dragleave', function (e) {
      if (!root.contains(e.relatedTarget)) { root.classList.remove('dropping'); }
    });
    root.addEventListener('drop', function (e) {
      root.classList.remove('dropping');
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
        e.preventDefault();
        addFiles(e.dataTransfer.files);
      }
    });
    input.addEventListener('paste', function (e) {
      var files = e.clipboardData && e.clipboardData.files;
      if (files && files.length) {
        e.preventDefault();
        addFiles(files);
      }
    });
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-action],[data-ask],[data-id],[data-delete],[data-discard],[data-unattach],[data-undo-reminder]');
    if (!t) { return; }
    if (t.dataset.undoReminder) {
      var reminderCard = t.closest('[data-reminder]');
      t.disabled = true;
      post('/ai/reminders/' + Number(t.dataset.undoReminder) + '/undo')
        .then(function (data) { renderReminder(reminderCard, data.reminder); })
        .catch(function () { t.disabled = false; });
      return;
    }
    if (t.dataset.unattach) {
      var key = Number(t.dataset.unattach);
      state.files = state.files.filter(function (f) { return f.key !== key; });
      renderFiles();
      return;
    }
    if (t.dataset.action === 'attach') {
      if (fileInput) { fileInput.click(); }
      return;
    }
    if (t.dataset.action === 'bill') { runCommand('/bill'); return; }
    if (t.dataset.discard) {
      var card = t.closest('[data-draft]');
      t.disabled = true;
      post('/ai/drafts/' + encodeURIComponent(t.dataset.discard) + '/discard')
        .then(function (data) { renderDraft(card, data.draft); })
        .catch(function () { t.disabled = false; });
      return;
    }
    if (t.dataset.action === 'new') { newChat(); }
    else if (t.dataset.action === 'toggle') { root.classList.toggle('side-open'); }
    else if (t.dataset.ask) { ask(t.dataset.ask); }
    else if (t.dataset.delete) {
      e.preventDefault();
      if (state.busy || !window.confirm('Delete this chat? Its reports stay available until they expire.')) { return; }
      var id = Number(t.dataset.delete);
      post('/ai/conversations/' + id + '/delete').then(function () {
        if (state.conversation === id) { newChat(); }
        loadList();
      });
    } else if (t.dataset.id) {
      e.preventDefault();
      open(Number(t.dataset.id));
    }
  });

  // the floating pop-up (launcher.blade.php) is on every page: it calls the server only once it is opened
  if (root.dataset.lazy === '1') {
    root.addEventListener('ejai:open', function () {
      if (!state.loaded) {
        state.loaded = true;
        loadList();
        loadCommands();
      }
    });
  } else {
    loadList();
    loadCommands();
  }
})();
