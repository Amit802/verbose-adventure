/* NAB Staff Portal, screen behaviour.
   All requests go to admin-ajax.php (action=nab_staff, do=<task>) with the page nonce.
   Text from the server or from people is always set with textContent. */
(function () {
'use strict';
var CFG = window.NABSTAFF || {};
var $ = function (id) { return document.getElementById(id); };

function el(tag, cls, text) {
  var e = document.createElement(tag);
  if (cls) e.className = cls;
  if (text != null) e.textContent = text;
  return e;
}
function post(task, data) {
  var body = data instanceof FormData ? data : new FormData();
  if (!(data instanceof FormData) && data) Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
  body.append('action', 'nab_staff');
  body.append('do', task);
  body.append('nonce', CFG.nonce);
  return fetch(CFG.ajax, { method: 'POST', credentials: 'same-origin', body: body })
    .then(function (r) { return r.json().catch(function () { return { success: false, data: { message: 'Something went wrong. Please try again.' } }; }); })
    .then(function (j) {
      if (j && j.success) return j.data;
      throw new Error((j && j.data && j.data.message) || 'Something went wrong. Please try again.');
    }, function () { throw new Error('Connection problem. Please check your internet and try again.'); });
}
function show(node, on) { if (node) node.hidden = !on; }
function badge(text, tone) { return el('span', 'badge ' + (tone || ''), text); }
function fileList(files) {
  var wrap = el('div', 'files');
  (files || []).forEach(function (f) {
    var a = el('a', f.image ? 'file-thumb' : 'file-link'); a.href = f.url; a.target = '_blank'; a.rel = 'noopener';
    if (f.image) { var img = new Image(); img.src = f.url; img.alt = f.name; img.loading = 'lazy'; a.title = f.name + ' (' + f.size + ')'; a.appendChild(img); }
    else { a.appendChild(el('b', null, f.name)); a.appendChild(el('span', null, f.size)); }
    wrap.appendChild(a);
  });
  return wrap;
}
/* Files picked for a message: max 5, 10 MB each (the server checks again). */
function checkFiles(files) {
  var maxF = CFG.fileMax || 10485760, maxT = CFG.postMax || maxF, total = 0, mb = function (n) { return (Math.round(n / 104857.6) / 10) + ' MB'; };
  if (files.length > 5) return 'Please attach up to 5 files at a time.';
  for (var i = 0; i < files.length; i++) { total += files[i].size; if (files[i].size > maxF) return '"' + files[i].name + '" is bigger than ' + mb(maxF) + '.'; }
  if (total > maxT - 65536) return 'Together these files are bigger than ' + mb(maxT) + ' (the website limit). Send fewer files, and the rest in another message.';
  return '';
}
function initials(name) { var p = String(name || '').trim().split(/\s+/); return ((p[0] || '').charAt(0) + (p[1] || '').charAt(0)).toUpperCase() || '?'; }

/* ── Reply Assistant ─────────────────────────────────────── */
if ($('replyForm')) {
  var tone = 'standard', lastAi = null;
  var memberTimer = null;

  function memberCard(m) {
    var box = $('memberCard'); box.textContent = '';
    if (!m) return;
    var card = el('div', 'mini');
    var av = el('div', 'av', initials(m.name)); av.style.cssText = 'width:32px;height:32px;font-size:12px;background:var(--brand-soft);color:var(--brand)';
    var mid = el('div'); mid.style.flex = '1';
    mid.appendChild(el('b', null, m.name));
    mid.appendChild(el('span', null, [m.memberId, 'Member since ' + m.since, 'Last login ' + m.lastLogin].filter(Boolean).join(' · ')));
    card.appendChild(av); card.appendChild(mid); card.appendChild(badge(m.membership, m.tone));
    box.appendChild(card);
  }
  $('memberEmail').addEventListener('input', function () {
    clearTimeout(memberTimer);
    var v = this.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { memberCard(null); return; }
    memberTimer = setTimeout(function () {
      post('member_brief', { email: v }).then(function (d) {
        if (d.member) memberCard(d.member);
        else { var b = $('memberCard'); b.textContent = ''; b.appendChild(el('p', 'hint', 'No member found with this email. The reply will still work, just without their details.')); }
      }).catch(function () {});
    }, 450);
  });

  function setBusy(on) {
    show($('rLoad'), on); $('rLoad').style.display = on ? 'flex' : 'none';
    $('suggest').disabled = on; $('again').disabled = on;
    document.querySelectorAll('#tones [data-tone]').forEach(function (b) { b.disabled = on; });
  }
  function renderReply(d) {
    lastAi = d;
    $('rSummary').textContent = d.summary || '';
    var tags = $('rTags'); tags.textContent = '';
    (d.tags || []).forEach(function (t) { tags.appendChild(el('span', 'tag', t)); });
    if (d.mood === 'unhappy' || d.mood === 'angry') tags.appendChild(el('span', 'tag warn', d.mood === 'angry' ? 'Upset' : 'Unhappy'));
    show($('rNotCovered'), d.covered === false);
    $('replyText').value = d.reply || '';
    var src = $('rSources'); src.textContent = '';
    if (d.sources && d.sources.length) {
      src.appendChild(document.createTextNode('Based on: '));
      d.sources.slice(0, 4).forEach(function (s) { src.appendChild(el('span', 'src', s)); });
    } else if (d.noDocs) {
      src.appendChild(document.createTextNode('No documents were used. Add our policies in Documents for better replies.'));
    }
    if (d.hidden) src.appendChild(el('span', 'muted', ' · ' + d.hidden + (d.hidden === 1 ? ' number was' : ' numbers were') + ' hidden'));
    if (d.member) memberCard(d.member);
    show($('rEmpty'), false); show($('rErr'), false); show($('rOut'), true);
    autoGrow($('replyText'));
  }
  function suggest() {
    var msg = $('custMsg').value.trim();
    if (msg.length < 5) { $('custMsg').focus(); return; }
    tone = 'standard';
    document.querySelectorAll('#tones [data-tone]').forEach(function (x) { x.classList.toggle('on', x.dataset.tone === 'standard'); });
    show($('rEmpty'), false); show($('rOut'), false); show($('rErr'), false); setBusy(true);
    post('reply', { message: msg, member: $('memberEmail').value.trim(), tone: tone })
      .then(renderReply)
      .catch(function (e) { $('rErr').textContent = e.message; show($('rErr'), true); show($('rEmpty'), !lastAi); })
      .then(function () { setBusy(false); });
  }
  $('replyForm').addEventListener('submit', function (e) { e.preventDefault(); suggest(); });
  $('again').addEventListener('click', suggest);
  $('clear').addEventListener('click', function () {
    $('custMsg').value = ''; $('memberEmail').value = ''; memberCard(null); lastAi = null;
    show($('rOut'), false); show($('rErr'), false); show($('rEmpty'), true); $('custMsg').focus();
  });
  document.querySelectorAll('#tones [data-tone]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (b.dataset.tone === tone || !$('replyText').value.trim()) return;
      var prev = tone; tone = b.dataset.tone;
      document.querySelectorAll('#tones [data-tone]').forEach(function (x) { x.classList.toggle('on', x === b); });
      setBusy(true); show($('rErr'), false);
      post('retone', { reply: $('replyText').value, tone: tone })
        .then(function (d) { $('replyText').value = d.reply; autoGrow($('replyText')); })
        .catch(function (e) {
          tone = prev; document.querySelectorAll('#tones [data-tone]').forEach(function (x) { x.classList.toggle('on', x.dataset.tone === prev); });
          $('rErr').textContent = e.message; show($('rErr'), true);
        })
        .then(function () { setBusy(false); });
    });
  });
  $('copy').addEventListener('click', function () {
    var t = $('replyText').value, c = $('copied');
    var done = function () { c.style.display = 'inline'; setTimeout(function () { c.style.display = 'none'; }, 2200); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(done, function () { $('replyText').select(); document.execCommand('copy'); done(); });
    else { $('replyText').select(); document.execCommand('copy'); done(); }
  });
  $('replyText').addEventListener('input', function () { autoGrow(this); });
  // Coming from Member Lookup: fill the member's email
  var pre = new URLSearchParams(location.search).get('member');
  if (pre) { $('memberEmail').value = pre; $('memberEmail').dispatchEvent(new Event('input')); }
}
function autoGrow(t) { if (!t) return; t.style.height = 'auto'; t.style.height = Math.max(300, t.scrollHeight + 4) + 'px'; }

/* ── Member Lookup ───────────────────────────────────────── */
if ($('lookupForm')) {
  var current = null;
  function listInto(ul, rows, emptyText) {
    ul.textContent = '';
    if (!rows || !rows.length) { ul.appendChild(el('li', 'muted', emptyText)); return; }
    rows.forEach(function (r) {
      var li = el('li'), left = el('div');
      if (r.url) { var a = el('a', 'plain', r.title); a.href = r.url; left.appendChild(a); }
      else left.appendChild(document.createTextNode(r.title));
      left.appendChild(el('small', null, r.detail));
      li.appendChild(left); li.appendChild(badge(r.status, r.tone));
      ul.appendChild(li);
    });
  }
  function openProfile(id) {
    show($('lkErr'), false);
    post('member_profile', { id: id }).then(function (d) {
      var m = d.member; current = m;
      show($('lkResults'), false); show($('lkProfile'), true); show($('pMsg'), false);
      $('pInit').textContent = initials(m.name); $('pName').textContent = m.name; $('pEmail').textContent = m.email;
      $('pId').textContent = m.memberId || '-'; $('pPhone').textContent = m.phone || '-'; $('pSince').textContent = m.since || '-';
      $('pMembership').textContent = m.membership; $('pMembership').className = 'badge ' + m.tone;
      $('pAccess').textContent = m.access; $('pLogin').textContent = m.lastLogin; $('pScore').textContent = m.score;
      $('pReply').href = CFG.staffUrl + 'reply/?member=' + encodeURIComponent(m.email);
      $('pNewTicket').href = CFG.staffUrl + 'tickets/?new=1&email=' + encodeURIComponent(m.email);
      if (m.accessUrl) { $('pAccessLink').href = m.accessUrl; show($('pAccessLink'), true); } else show($('pAccessLink'), false);
      listInto($('pDisputes'), m.disputes, 'No dispute letters.');
      listInto($('pCollections'), m.collections, 'No Collection Assistance requests.');
      $('pTickets').textContent = ''; $('pTickets').appendChild(el('li', 'muted', 'Loading…'));
      post('member_tickets', { id: m.id }).then(function (t) { listInto($('pTickets'), t.tickets, t.note || 'No tickets yet.'); })
        .catch(function (e) { listInto($('pTickets'), [], e.message); });
    }).catch(function (e) { $('lkErr').textContent = e.message; show($('lkErr'), true); });
  }
  function search(q) {
    show($('lkErr'), false);
    if (q.length < 2) { $('lkErr').textContent = 'Type at least 2 letters.'; show($('lkErr'), true); return; }
    post('member_search', { q: q }).then(function (d) {
      var rows = d.rows || [];
      if (rows.length === 1) { openProfile(rows[0].id); return; }
      show($('lkProfile'), false);
      var box = $('lkResults'); box.textContent = ''; show(box, true);
      if (!rows.length) { box.appendChild(el('p', 'empty-note', 'No member matches "' + q + '". Try their email address or Member ID.')); return; }
      var ul = el('ul', 'tlist');
      rows.forEach(function (r) {
        var li = el('li'), a = el('a'); a.href = '#';
        var av = el('span', 'av xs', initials(r.name));
        var mid = el('div'); mid.appendChild(el('b', null, r.name)); mid.appendChild(el('small', null, [r.email, r.memberId].filter(Boolean).join(' · ')));
        a.appendChild(av); a.appendChild(mid);
        a.addEventListener('click', function (e) { e.preventDefault(); openProfile(r.id); });
        li.appendChild(a); ul.appendChild(li);
      });
      box.appendChild(ul);
    }).catch(function (e) { $('lkErr').textContent = e.message; show($('lkErr'), true); });
  }
  $('lookupForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var q = $('lookupQ').value.trim();
    history.replaceState(null, '', location.pathname + (q ? '?q=' + encodeURIComponent(q) : ''));
    search(q);
  });
  $('pResend').addEventListener('click', function () {
    if (!current || !confirm('Send ' + current.name + ' an email with a link to set a new password?')) return;
    var b = this; b.disabled = true;
    post('member_resend', { id: current.id }).then(function (d) { $('pMsg').textContent = d.message; $('pMsg').className = 'ok-note'; show($('pMsg'), true); })
      .catch(function (e) { $('pMsg').textContent = e.message; $('pMsg').className = 'ok-note bad'; show($('pMsg'), true); })
      .then(function () { b.disabled = false; });
  });
  if ($('lookupQ').value.trim()) search($('lookupQ').value.trim());
}

/* ── Documents ───────────────────────────────────────────── */
if ($('docTable')) {
  var file = $('docFile');
  if (file) {
    var upForm = $('docUpload'), upList = $('upList'), drop = upForm.querySelector('.drop');
    var maxBytes = parseInt(upForm.dataset.max, 10) || 10485760, maxLabel = upForm.dataset.maxLabel || '10 MB';
    var chosen = [], items = [];
    function sizeLabel(b) { return b >= 1048576 ? (Math.round(b / 104857.6) / 10) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    function extOf(n) { var e = (n.split('.').pop() || '').toLowerCase(); return e === 'docx' ? 'DOC' : e.toUpperCase().slice(0, 4); }
    /** Status of one file in the list: wait | busy | ok | warn | bad */
    function setItem(i, state, text, pctDone, why) {
      var it = items[i]; if (!it) return;
      it.li.className = 'up-item' + (state === 'wait' ? '' : ' ' + state);
      it.st.textContent = '';
      if (state === 'busy') { var sp = el('span', 'spin dark'); it.st.appendChild(sp); }
      it.st.appendChild(document.createTextNode(text));
      it.bar.className = pctDone == null && state === 'busy' ? 'wait' : '';
      it.bar.style.width = (pctDone == null ? (state === 'wait' ? 0 : 100) : pctDone) + '%';
      if (why) { var w = it.li.querySelector('.up-why') || it.li.appendChild(el('div', 'up-why')); w.textContent = why; }
    }
    function showChosen(files) {
      chosen = [].slice.call(files || []); items = []; upList.textContent = '';
      var n = chosen.length;
      $('dropLabel').textContent = n === 1 ? 'Uploading 1 file' : n > 1 ? 'Uploading ' + n + ' files' : 'Click to upload files, or drop them here';
      $('docTitle').disabled = n > 1;
      $('docTitle').placeholder = n > 1 ? 'Each document is named after its file' : 'Document name (optional: type it before picking the file)';
      $('docMsg').textContent = ''; $('docMsg').className = 'form-msg up-msg';
      show(upList, n > 0);
      chosen.forEach(function (f, i) {
        var li = el('li', 'up-item'), ic = el('span', 'ficon ' + (extOf(f.name) === 'PDF' ? 'pdf' : 'doc'), extOf(f.name));
        var mid = el('div'), st = el('span', 'up-st'), barWrap = el('div', 'up-bar'), bar = el('i');
        mid.appendChild(el('div', 'up-name', f.name)); mid.appendChild(el('div', 'up-size', sizeLabel(f.size)));
        barWrap.appendChild(bar); mid.appendChild(barWrap);
        li.appendChild(ic); li.appendChild(mid); li.appendChild(st); upList.appendChild(li);
        items.push({ li: li, st: st, bar: bar });
        if (f.size > maxBytes) setItem(i, 'bad', 'Too big', null, 'Bigger than ' + maxLabel + '. Save it as a smaller file, or open it and paste the text instead.');
        else setItem(i, 'wait', 'Ready');
      });
      $('docSaveTxt').textContent = n > 1 ? 'Upload ' + n + ' files' : 'Upload';
    }
    // Uploading starts as soon as files are chosen or dropped (no extra click).
    var uploading = false;
    function chooseAndUpload(files) { if (uploading) return; showChosen(files); if (chosen.length) upForm.requestSubmit ? upForm.requestSubmit() : upForm.dispatchEvent(new Event('submit', { cancelable: true })); }
    file.addEventListener('change', function () { chooseAndUpload(this.files); });
    ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('drag'); }); });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) { try { file.files = e.dataTransfer.files; } catch (er) {} chooseAndUpload(e.dataTransfer.files); } });
    $('docPasteBtn').addEventListener('click', function () { show($('docPasteBox'), $('docPasteBox').hidden); });

    /** Same as post(), with upload progress (fetch can't report it). */
    function postWithProgress(task, fd, onProgress) {
      return new Promise(function (resolve, reject) {
        fd.append('action', 'nab_staff'); fd.append('do', task); fd.append('nonce', CFG.nonce);
        var x = new XMLHttpRequest();
        x.open('POST', CFG.ajax); x.withCredentials = true;
        x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(Math.round(e.loaded / e.total * 100)); };
        x.upload.onload = function () { onProgress(100); };
        x.onload = function () {
          var j = null; try { j = JSON.parse(x.responseText); } catch (er) {}
          if (j && j.success) return resolve(j.data);
          if (!j && (x.status === 413 || x.responseText === '0' || x.responseText === '-1')) return reject(new Error('The website refused this file. It is probably too big for the server (' + maxLabel + ').'));
          reject(new Error((j && j.data && j.data.message) || 'Something went wrong. Please try again.'));
        };
        x.onerror = function () { reject(new Error('Connection problem. Please check your internet and try again.')); };
        x.send(fd);
      });
    }
    function busy(on, text) {
      $('docSave').disabled = on; $('docPasteBtn').disabled = on; file.disabled = on;
      upForm.querySelector('.spin').hidden = !on;
      $('docSaveTxt').textContent = on ? text : (chosen.length > 1 ? 'Upload ' + chosen.length + ' files' : 'Upload');
    }
    /** Put a just-uploaded document at the top of the table (same markup as documents.php), no page refresh. */
    function addRow(d) {
      if (!d || !d.id) return;
      var tbody = document.querySelector('#docTable tbody'), ext = d.ext === 'DOCX' ? 'DOC' : d.ext;
      var tr = el('tr', 'is-new'); tr.dataset.id = d.id; tr.dataset.title = String(d.title).toLowerCase();
      var td = el('td'), wrap = el('div', 'file'), box = el('div'), acts = el('div', 'doc-actions');
      wrap.appendChild(el('span', 'ficon ' + (d.ext === 'PDF' ? 'pdf' : 'doc'), ext));
      box.appendChild(el('span', 'doc-title', d.title)); box.appendChild(el('span', 'new-tag', 'New'));
      function btn(text, act, cls) { var b = el('button', 'linkbtn' + (cls ? ' ' + cls : ''), text); b.type = 'button'; b.dataset.act = act; return b; }
      function dot() { return document.createTextNode(' \u00b7 '); }
      acts.appendChild(btn('View text', 'view'));
      if (d.fileUrl) { acts.appendChild(dot()); var a = el('a', 'linkbtn', 'Download'); a.href = d.fileUrl; acts.appendChild(a); }
      acts.appendChild(dot()); acts.appendChild(btn('Edit text', 'edit'));
      acts.appendChild(dot()); acts.appendChild(btn('Delete', 'delete', 'danger'));
      if (!d.words) { acts.appendChild(document.createTextNode(' ')); acts.appendChild(badge('No text', 'warn')); }
      box.appendChild(acts); wrap.appendChild(box); td.appendChild(wrap); tr.appendChild(td);
      tr.appendChild(el('td', '', d.by)); tr.appendChild(el('td', '', d.updated));
      var tdS = el('td'); tdS.style.textAlign = 'right';
      var sw = el('button', 'switch' + (d.ai ? '' : ' off')); sw.type = 'button'; sw.dataset.act = 'toggle'; sw.setAttribute('aria-label', 'Used by the assistant');
      tdS.appendChild(sw); tr.appendChild(tdS);
      tbody.insertBefore(tr, tbody.firstChild);
      show($('docEmpty'), false);
    }
    /** Reset the form for the next upload, keeping the per-file results on screen. */
    function resetForm() {
      chosen = []; try { file.value = ''; } catch (er) {}
      $('dropLabel').textContent = 'Click to upload more files, or drop them here';
      $('docTitle').disabled = false; $('docTitle').value = ''; $('docTitle').placeholder = 'Document name (optional: type it before picking the file)';
      $('docSaveTxt').textContent = 'Upload';
    }

    upForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var msg = $('docMsg'), text = (upForm.elements.text.value || '').trim();
      if (uploading) return;
      if (!chosen.length && !text) { file.click(); return; } // nothing yet: open the file picker
      // Pasted text (no file): one document.
      if (!chosen.length) {
        var fd = new FormData(upForm); fd.delete('file');
        busy(true, 'Saving…'); msg.textContent = ''; msg.className = 'form-msg up-msg';
        post('doc_upload', fd).then(function (d) {
          addRow(d.doc); busy(false);
          upForm.elements.text.value = ''; $('docTitle').value = ''; show($('docPasteBox'), false);
          msg.textContent = 'Saved. It\u2019s at the top of the list, marked New.'; msg.className = 'form-msg up-msg ok';
        }).catch(function (er) { msg.textContent = er.message; msg.className = 'form-msg up-msg bad'; busy(false); });
        return;
      }
      // Files: one after another, so a big or broken file doesn't stop the rest.
      var ids = [], failed = 0, warned = 0, single = chosen.length === 1;
      uploading = true;
      msg.textContent = ''; msg.className = 'form-msg up-msg';
      function next(i) {
        if (i >= chosen.length) return done();
        var f = chosen[i];
        busy(true, single ? 'Uploading…' : 'Uploading ' + (i + 1) + ' of ' + chosen.length + '…');
        if (f.size > maxBytes) { failed++; return next(i + 1); } // already marked "Too big"
        setItem(i, 'busy', 'Uploading 0%', 0);
        var fd = new FormData();
        fd.append('file', f, f.name);
        if (single) fd.append('title', $('docTitle').value);
        postWithProgress('doc_upload', fd, function (pc) {
          setItem(i, 'busy', pc < 100 ? 'Uploading ' + pc + '%' : 'Reading the text…', pc < 100 ? pc : null);
        }).then(function (d) {
          if (d.doc && d.doc.id) { ids.push(d.doc.id); addRow(d.doc); }
          if (d.noText) { warned++; setItem(i, 'warn', 'Saved, no text', null, 'We couldn’t read any text from it (maybe a scanned PDF). Open it with Edit text and paste the text in, or the assistant can’t use it.'); }
          else setItem(i, 'ok', 'Uploaded');
        }, function (er) { failed++; setItem(i, 'bad', 'Not uploaded', null, er.message); })
          .then(function () { next(i + 1); });
      }
      function done() {
        var n = chosen.length, ok = ids.length;
        uploading = false; resetForm(); busy(false);
        if (ok === n && !warned) {
          msg.textContent = (n === 1 ? 'Uploaded. ' : 'All ' + n + ' files uploaded. ') + 'You\u2019ll find ' + (n === 1 ? 'it' : 'them') + ' at the top of the list, marked New. The assistant uses ' + (n === 1 ? 'it' : 'them') + ' from the next reply.';
          msg.className = 'form-msg up-msg ok';
        } else {
          msg.textContent = ok + ' of ' + n + ' uploaded.' + (failed ? ' See the red files above for why.' : '') + (warned ? ' Check the files marked "no text".' : '');
          msg.className = 'form-msg up-msg ' + (ok ? 'ok' : 'bad');
        }
      }
      next(0);
    });
  }
  $('docSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('#docTable tbody tr').forEach(function (tr) { tr.hidden = q && tr.dataset.title.indexOf(q) === -1; });
  });
  var editing = 0;
  function modal(on) { show($('docModal'), on); document.body.style.overflow = on ? 'hidden' : ''; }
  $('dmClose').addEventListener('click', function () { modal(false); });
  $('docModal').addEventListener('click', function (e) { if (e.target === this) modal(false); });
  $('docTable').addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]'); if (!b) return;
    var tr = b.closest('tr'), id = tr.dataset.id, act = b.dataset.act;
    if (act === 'toggle') {
      if (b.disabled) return;
      b.disabled = true;
      post('doc_toggle', { id: id }).then(function (d) { b.classList.toggle('off', !d.ai); }).catch(function (er) { alert(er.message); }).then(function () { b.disabled = false; });
    } else if (act === 'delete') {
      if (!confirm('Delete "' + tr.querySelector('.doc-title').textContent + '"? This can\'t be undone.')) return;
      post('doc_delete', { id: id }).then(function () { tr.remove(); if (!document.querySelector('#docTable tbody tr')) show($('docEmpty'), true); }).catch(function (er) { alert(er.message); });
    } else if (act === 'view' || act === 'edit') {
      editing = act === 'edit' ? id : 0;
      $('dmTitle').textContent = 'Loading…'; $('dmText').value = ''; $('dmMsg').textContent = '';
      $('dmText').readOnly = act !== 'edit'; show($('dmActions'), act === 'edit'); show($('dmName'), act === 'edit');
      modal(true);
      post('doc_text', { id: id }).then(function (d) {
        $('dmTitle').textContent = act === 'edit' ? 'Edit text' : d.title; $('dmName').value = d.title;
        $('dmText').value = d.text || (act === 'edit' ? '' : 'No text yet.');
        if (act === 'edit') $('dmText').focus();
      }).catch(function (er) { $('dmTitle').textContent = er.message; });
    }
  });
  if ($('dmSave')) $('dmSave').addEventListener('click', function () {
    if (!editing) return;
    var b = this; b.disabled = true; $('dmMsg').textContent = 'Saving…';
    post('doc_save', { id: editing, title: $('dmName').value, text: $('dmText').value })
      .then(function () { $('dmMsg').textContent = 'Saved.'; setTimeout(function () { location.reload(); }, 600); })
      .catch(function (er) { $('dmMsg').textContent = er.message; })
      .then(function () { b.disabled = false; });
  });
}

/* ── Team Discussions ────────────────────────────────────── */
if ($('topics') && window.NABSTAFF_TOPICS) {
  var T = window.NABSTAFF_TOPICS, filter = '';
  function comment(c) {
    var m = el('div', 'msg'); m.appendChild(el('div', 'av sm', c.init));
    var b = el('div', 'bubble'), meta = el('div', 'meta');
    meta.appendChild(el('b', null, c.name)); meta.appendChild(el('span', null, c.when));
    b.appendChild(meta); b.appendChild(document.createTextNode(c.text)); m.appendChild(b);
    return m;
  }
  function topicCard(t) {
    var card = el('div', 'card topic'); card.id = 'topic-' + t.id;
    var vote = el('button', 'vote' + (t.voted ? ' on' : '')); vote.type = 'button'; vote.setAttribute('aria-label', 'Vote');
    vote.innerHTML = '<svg class="i" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>';
    var count = el('b', null, String(t.votes)); vote.appendChild(count);
    vote.addEventListener('click', function () {
      vote.disabled = true;
      post('topic_vote', { id: t.id }).then(function (d) { t.votes = d.votes; t.voted = d.voted; count.textContent = d.votes; vote.classList.toggle('on', d.voted); })
        .catch(function (e) { alert(e.message); }).then(function () { vote.disabled = false; });
    });
    var body = el('div', 'topic-body');
    var head = el('div', 'row'); head.style.cssText = 'gap:8px;margin-bottom:4px';
    head.appendChild(el('b', 'topic-title', t.title)); head.appendChild(badge(t.statusLabel, t.statusTone));
    body.appendChild(head);
    if (t.body) body.appendChild(el('p', null, t.body));
    var meta = el('div', 'topic-meta');
    meta.appendChild(el('span', 'tag', t.typeLabel)); meta.appendChild(el('span', null, t.author)); meta.appendChild(el('span', null, t.when));
    var toggle = el('button', 'linkbtn', t.comments.length ? t.comments.length + (t.comments.length === 1 ? ' comment' : ' comments') : 'Comment'); toggle.type = 'button';
    meta.appendChild(toggle);
    if (t.canEdit) {
      var sel = el('select', 'in sm status-sel');
      Object.keys(T.statuses).forEach(function (k) { var o = el('option', null, T.statuses[k]); o.value = k; if (k === t.status) o.selected = true; sel.appendChild(o); });
      sel.addEventListener('change', function () { post('topic_status', { id: t.id, status: sel.value }).then(function (d) { replace(d.topic); }).catch(function (e) { alert(e.message); }); });
      meta.appendChild(sel);
      var del = el('button', 'linkbtn danger', 'Delete'); del.type = 'button';
      del.addEventListener('click', function () { if (confirm('Delete this topic and its comments?')) post('topic_delete', { id: t.id }).then(function () { T.topics = T.topics.filter(function (x) { return x.id !== t.id; }); render(); }).catch(function (e) { alert(e.message); }); });
      meta.appendChild(del);
    }
    body.appendChild(meta);
    var box = el('div', 'comments'); box.hidden = !t.comments.length || !t._open;
    t.comments.forEach(function (c) { box.appendChild(comment(c)); });
    var form = el('form', 'row'); var inp = el('input', 'in sm'); inp.placeholder = 'Write a comment'; inp.style.flex = '1'; inp.maxLength = 2000;
    var send = el('button', 'btn small', 'Comment'); send.type = 'submit';
    form.appendChild(inp); form.appendChild(send); box.appendChild(form);
    form.addEventListener('submit', function (e) {
      e.preventDefault(); if (!inp.value.trim()) return; send.disabled = true;
      post('topic_comment', { id: t.id, text: inp.value }).then(function (d) { d.topic._open = true; replace(d.topic); }).catch(function (er) { alert(er.message); send.disabled = false; });
    });
    toggle.addEventListener('click', function () { box.hidden = !box.hidden; t._open = !box.hidden; if (!box.hidden) inp.focus(); });
    body.appendChild(box);
    card.appendChild(vote); card.appendChild(body);
    return card;
  }
  function replace(t) { T.topics = T.topics.map(function (x) { return x.id === t.id ? t : x; }); render(); }
  function render() {
    var wrap = $('topics'); wrap.textContent = '';
    var list = T.topics.filter(function (t) { return !filter || t.type === filter; });
    list.forEach(function (t) { wrap.appendChild(topicCard(t)); });
    show($('topicsEmpty'), !list.length);
  }
  $('topicFilter').addEventListener('click', function (e) {
    var c = e.target.closest('.chip'); if (!c) return;
    filter = c.dataset.type; this.querySelectorAll('.chip').forEach(function (x) { x.classList.toggle('on', x === c); }); render();
  });
  $('newTopic').addEventListener('click', function () { show($('newTopicBox'), true); $('newTopicBox').elements.title.focus(); });
  $('cancelTopic').addEventListener('click', function () { show($('newTopicBox'), false); });
  $('newTopicBox').addEventListener('submit', function (e) {
    e.preventDefault(); var f = this, btn = f.querySelector('[type=submit]'); btn.disabled = true; $('topicMsg').textContent = '';
    post('topic_create', new FormData(f)).then(function (d) { T.topics.unshift(d.topic); f.reset(); show(f, false); render(); })
      .catch(function (er) { $('topicMsg').textContent = er.message; }).then(function () { btn.disabled = false; });
  });
  render();
  if (location.hash) { var target = document.querySelector(location.hash); if (target) target.scrollIntoView({ block: 'center' }); }
}

/* ── People (managers) ───────────────────────────────────── */
if ($('teamTable') && window.NABSTAFF_TEAM) {
  var TM = window.NABSTAFF_TEAM;
  function teamRow(p) {
    var tr = el('tr'); tr.dataset.id = p.id;
    var td = el('td'), who = el('div', 'file'), av = el('span', 'av xs', p.init), txt = el('div');
    txt.appendChild(el('b', null, p.name + (p.me ? ' (you)' : ''))); txt.appendChild(el('small', 'muted', p.email));
    who.appendChild(av); who.appendChild(txt); td.appendChild(who); tr.appendChild(td);
    var rt = el('td');
    if (p.admin || p.me) rt.appendChild(badge(p.roleLabel, p.admin ? 'blue' : ''));
    else {
      var sel = el('select', 'in sm status-sel'); sel.setAttribute('aria-label', 'Role for ' + p.name);
      Object.keys(TM.roles).forEach(function (k) { var o = el('option', null, TM.roles[k]); o.value = k; if (k === p.role) o.selected = true; sel.appendChild(o); });
      sel.addEventListener('change', function () {
        sel.disabled = true;
        post('team_role', { id: p.id, role: sel.value }).then(function (d) { replaceP(d.person); })
          .catch(function (e) { alert(e.message); sel.value = p.role; sel.disabled = false; });
      });
      rt.appendChild(sel);
    }
    tr.appendChild(rt);
    var lt = el('td'); if (p.lastLogin) lt.textContent = p.lastLogin; else lt.appendChild(badge(p.invited ? 'Invited ' + p.invited + ', not logged in yet' : 'Not logged in yet', 'warn')); tr.appendChild(lt);
    var at = el('td'); at.style.textAlign = 'right'; at.style.whiteSpace = 'nowrap';
    if (!p.admin && !p.me) {
      var rs = el('button', 'linkbtn', 'Resend invite'); rs.type = 'button';
      rs.addEventListener('click', function () {
        rs.disabled = true;
        post('team_resend', { id: p.id }).then(function (d) { replaceP(d.person); flash(d.message, true); })
          .catch(function (e) { flash(e.message, false); rs.disabled = false; });
      });
      var rm = el('button', 'linkbtn danger', 'Remove'); rm.type = 'button';
      rm.addEventListener('click', function () {
        if (!confirm('Remove ' + p.name + ' from the staff portal? They will be logged out and can\'t log in again.')) return;
        rm.disabled = true;
        post('team_remove', { id: p.id }).then(function () { TM.people = TM.people.filter(function (x) { return x.id !== p.id; }); renderTeam(); flash(p.name + ' has been removed.', true); })
          .catch(function (e) { flash(e.message, false); rm.disabled = false; });
      });
      at.appendChild(rs); at.appendChild(document.createTextNode(' · ')); at.appendChild(rm);
    }
    tr.appendChild(at);
    return tr;
  }
  function flash(text, good) { var m = $('teamMsg'); m.textContent = text; m.className = 'form-msg ' + (good ? 'good' : 'bad'); }
  function replaceP(p) { if (!p) return; TM.people = TM.people.map(function (x) { return x.id === p.id ? p : x; }); renderTeam(); }
  function renderTeam() { var b = $('teamTable').tBodies[0]; b.textContent = ''; TM.people.forEach(function (p) { b.appendChild(teamRow(p)); }); }
  renderTeam();
  $('teamAdd').addEventListener('submit', function (e) {
    e.preventDefault(); var f = this, btn = f.querySelector('[type=submit]'); btn.disabled = true; flash('Adding…', true);
    post('team_add', new FormData(f)).then(function (d) {
      if (d.person) { TM.people = TM.people.filter(function (x) { return x.id !== d.person.id; }); TM.people.push(d.person); }
      f.reset(); renderTeam(); flash(d.message, true);
    }).catch(function (er) { flash(er.message, false); }).then(function () { btn.disabled = false; });
  });
}


/* ── Tickets list ────────────────────────────────────────── */
if ($('s-tickets')) {
  var nb = $('newTicketBox');
  $('newTicket').addEventListener('click', function () { show(nb, true); nb.elements.email.focus(); });
  $('cancelTicket').addEventListener('click', function () { show(nb, false); });
  nb.addEventListener('submit', function (e) {
    e.preventDefault(); var btn = nb.querySelector('[type=submit]');
    var bad = checkFiles(nb.elements['files[]'] ? nb.elements['files[]'].files : []);
    if (bad) { $('newTicketMsg').textContent = bad; return; }
    btn.disabled = true; $('newTicketMsg').textContent = 'Creating…';
    post('ticket_create', new FormData(nb)).then(function (d) { location.href = d.url; })
      .catch(function (er) { $('newTicketMsg').textContent = er.message; btn.disabled = false; });
  });
  if (!nb.hidden) (nb.elements.email.value ? nb.elements.subject : nb.elements.email).focus();
  var tt = $('ticketTable');
  if (tt) tt.addEventListener('click', function (e) {
    var take = e.target.closest('[data-take]');
    if (take) {
      e.stopPropagation(); take.disabled = true;
      post('ticket_update', { id: take.dataset.take, field: 'assignee', value: CFG.me }).then(function () {
        var who = el('span', 'who'); who.appendChild(el('span', 'av xs', 'Y')); who.appendChild(document.createTextNode('You')); take.replaceWith(who);
      }).catch(function (er) { alert(er.message); take.disabled = false; });
      return;
    }
    var tr = e.target.closest('tr[data-url]');
    if (tr && !e.target.closest('a')) location.href = tr.dataset.url;
  });
}

/* ── One ticket ──────────────────────────────────────────── */
if ($('tThread') && window.NABSTAFF_TICKET) {
  var TK = window.NABSTAFF_TICKET, mode = 'reply', aiReply = '';
  function renderTicket(t) {
    TK.ticket = t;
    var box = $('tThread'); box.textContent = '';
    t.thread.forEach(function (m) {
      if (m.t === 'event') { var ev = el('div', 'event-line'); ev.textContent = m.name + ' ' + m.text + ' · ' + m.when; box.appendChild(ev); return; }
      var row = el('div', 'msg' + (m.t === 'note' ? ' note-msg' : '') + (m.t === 'staff' ? ' staff-msg' : ''));
      row.appendChild(el('div', 'av sm', m.init));
      var b = el('div', 'bubble'), meta = el('div', 'meta');
      meta.appendChild(el('b', null, m.name)); meta.appendChild(el('span', null, (m.t === 'note' ? 'Internal note · ' : (m.t === 'staff' ? 'Reply · ' : '')) + m.when));
      b.appendChild(meta); if (m.text) b.appendChild(el('div', 'text', m.text));
      if (m.files && m.files.length) b.appendChild(fileList(m.files));
      row.appendChild(b); box.appendChild(row);
    });
    var badgeEl = $('tStatusBadge'); badgeEl.textContent = t.statusLabel; badgeEl.className = 'badge ' + t.tone;
    $('tTopicTag').textContent = t.category;
    show($('tTake'), t.assignee !== TK.me);
    show($('tResolve'), t.status !== 'resolved' && t.status !== 'closed');
    document.querySelectorAll('#s-ticket select[data-field]').forEach(function (s) { s.value = String(t[s.dataset.field]); s.disabled = false; });
  }
  renderTicket(TK.ticket);
  var picked = [];
  function drawPicked() {
    var l = $('tFileList'); l.textContent = '';
    picked.forEach(function (f, i) {
      var c = el('span', 'attach-chip', f.name), x = el('button', null, '\u00d7'); x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + f.name);
      x.addEventListener('click', function () { picked.splice(i, 1); drawPicked(); }); c.appendChild(x); l.appendChild(c);
    });
  }
  $('tFiles').addEventListener('change', function () {
    var all = picked.concat(Array.prototype.slice.call(this.files)), bad = checkFiles(all);
    this.value = '';
    if (bad) { tMsg(bad, false); return; }
    picked = all; drawPicked(); tMsg('', true);
  });
  function tMsg(text, good) { var m = $('tMsg'); m.textContent = text; m.className = 'form-msg ' + (good ? 'good' : 'bad'); }
  function update(field, value) {
    return post('ticket_update', { id: TK.ticket.id, field: field, value: value }).then(function (d) { renderTicket(d.ticket); if (d.message) tMsg(d.message, true); }).catch(function (e) { tMsg(e.message, false); renderTicket(TK.ticket); });
  }
  document.querySelectorAll('#s-ticket select[data-field]').forEach(function (s) {
    s.addEventListener('change', function () { s.disabled = true; update(s.dataset.field, s.value); });
  });
  $('tTake').addEventListener('click', function () { update('assignee', TK.me); });
  $('tResolve').addEventListener('click', function () { update('status', 'resolved'); });
  if ($('tDelete')) $('tDelete').addEventListener('click', function () {
    if (!confirm('Delete ticket #' + TK.ticket.num + ' for good? The member will no longer see it either.')) return;
    post('ticket_delete', { id: TK.ticket.id }).then(function () { location.href = TK.listUrl; }).catch(function (e) { alert(e.message); });
  });
  $('tTabs').addEventListener('click', function (e) {
    var b = e.target.closest('[data-mode]'); if (!b) return;
    mode = b.dataset.mode;
    document.querySelectorAll('#tTabs .tab').forEach(function (x) { x.classList.toggle('on', x === b); });
    var note = mode === 'note';
    $('tText').placeholder = note ? 'Write a note for the team. The member never sees it.' : 'Write your reply';
    $('tSend').textContent = note ? 'Add note' : 'Send reply';
    show($('tSuggest'), !note); show($('tAfter'), !note); show($('tSafe'), !note); if (note) show($('tAi'), false);
    $('tText').classList.toggle('note-in', note);
  });
  $('tSend').addEventListener('click', function () {
    var text = $('tText').value.trim(), b = this;
    if (!text && !picked.length) { tMsg(mode === 'note' ? 'Write the note first.' : 'Write the reply first.', false); return; }
    if (mode === 'reply' && aiReply && text === aiReply.trim() && !confirm('You haven\'t changed the AI suggestion. Send it as it is?')) return;
    b.disabled = true; tMsg(mode === 'note' ? 'Saving…' : 'Sending…', true);
    var data = new FormData(); data.append('id', TK.ticket.id); data.append('text', text);
    if (mode === 'reply') data.append('after', $('tAfter').value);
    picked.forEach(function (f) { data.append('files[]', f); });
    post(mode === 'note' ? 'ticket_note' : 'ticket_reply', data).then(function (d) {
      renderTicket(d.ticket); $('tText').value = ''; picked = []; drawPicked(); aiReply = ''; show($('tAi'), false); tMsg(d.message, true);
      var th = $('tThread'); th.lastChild && th.lastChild.scrollIntoView({ block: 'nearest' });
    }).catch(function (e) { tMsg(e.message, false); }).then(function () { b.disabled = false; });
  });
  $('tSuggest').addEventListener('click', function () {
    var b = this; b.disabled = true; show($('tErr'), false); tMsg('Reading the ticket and our policies…', true);
    post('ticket_suggest', { id: TK.ticket.id }).then(function (d) {
      aiReply = d.reply; $('tText').value = d.reply; tMsg('', true);
      $('tAiSum').textContent = d.summary;
      $('tAiSrc').textContent = d.sources && d.sources.length ? 'Based on ' + d.sources.slice(0, 3).join(', ') : 'No documents matched, so it is general';
      show($('tAiNot'), !d.covered); show($('tAi'), true);
    }).catch(function (e) { $('tErr').textContent = e.message; show($('tErr'), true); tMsg('', true); }).then(function () { b.disabled = false; });
  });
  $('tTones').addEventListener('click', function (e) {
    var b = e.target.closest('[data-tone]'); if (!b || !$('tText').value.trim()) return;
    b.disabled = true;
    post('retone', { reply: $('tText').value, tone: b.dataset.tone }).then(function (d) { aiReply = d.reply; $('tText').value = d.reply; })
      .catch(function (er) { $('tErr').textContent = er.message; show($('tErr'), true); }).then(function () { b.disabled = false; });
  });
}

})();
