<?php
/**
 * Template Name: NAB Support Center
 * Members open a ticket, see their tickets and the team's replies, and answer.
 * v1.28.0: tickets live in the NAB Staff Portal (inc/support.php), not Freshdesk.
 *
 * @package NAB_Member_Portal
 * @since   1.6.3
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// Prevent caching of this page
if ( ! headers_sent() ) {
    header( 'Cache-Control: no-cache, no-store, must-revalidate' );
    header( 'Pragma: no-cache' );
}
if ( ! is_user_logged_in() ) { wp_redirect( wp_login_url( get_permalink() ) ); exit; }

$user       = wp_get_current_user();
$uid        = $user->ID;
$first_name = get_user_meta( $uid, 'nab_first_name', true ) ?: $user->first_name ?: 'Member';
$last_name  = get_user_meta( $uid, 'nab_last_name',  true ) ?: $user->last_name  ?: '';
$email      = $user->user_email;

$open_num   = absint( $_GET['ticket'] ?? 0 );

$notifications = function_exists('nab_get_user_notifications') ? nab_get_user_notifications($uid) : [];

nab_head_open('Support Center | NAB Member Portal');
?>
<style>
.nab-support-wrap{max-width:860px;margin:0 auto;padding-bottom:40px}

/* Tabs */
.nab-support-tabs{display:flex;gap:4px;border-bottom:2px solid var(--nab-line);margin-bottom:24px}
.nab-support-tab{display:inline-flex;align-items:center;gap:6px;background:none;border:none;padding:11px 22px;font-size:14px;color:var(--nab-text-2);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;font-weight:500;transition:.15s}
.nab-support-tab.active,.nab-support-tab:hover{color:var(--nab-brand);border-bottom-color:var(--nab-brand)}
.nab-support-pane{display:none}
.nab-support-pane.active{display:block}

/* Form */
.nab-support-card{background:var(--nab-surface);border:1px solid var(--nab-line);border-radius:var(--nab-radius);padding:28px 32px;box-shadow:var(--nab-shadow);margin-bottom:20px}
.nab-support-card h3{margin:0 0 20px;color:var(--nab-text);font-size:17px}
.nab-sf-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px}
.nab-sf-row{display:flex;flex-direction:column;gap:6px;margin-bottom:16px}
.nab-sf-row label{font-size:12px;font-weight:700;color:var(--nab-text-2)}
.nab-sf-row.full{grid-column:1/-1}
.nab-sf-input{width:100%;padding:11px 14px;border:1.5px solid var(--nab-line);border-radius:8px;font-size:13px;transition:.15s;box-sizing:border-box;font-family:inherit}
.nab-sf-input:focus{outline:none;border-color:var(--nab-brand)}
.nab-sf-textarea{min-height:120px;resize:vertical}
.nab-sf-select{appearance:none;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2394a3b8' stroke-width='1.5' fill='none'/%3E%3C/svg%3E") no-repeat right 14px center}
.nab-submit-btn{background:var(--nab-brand);color:#fff;border:none;border-radius:10px;padding:13px 32px;font-size:14px;font-weight:700;cursor:pointer;transition:.15s}
.nab-submit-btn:hover{background:var(--nab-brand-strong)}
.nab-submit-btn:disabled{background:var(--nab-text-3);cursor:not-allowed}

/* Success */
.nab-ticket-success{background:#dcfce7;border:1.5px solid #16a34a;border-radius:12px;padding:24px;text-align:center;display:none}
.nab-ticket-success-icon{color:var(--nab-good);margin-bottom:12px;display:flex;justify-content:center}
.nab-ticket-success-title{font-size:18px;font-weight:800;color:#166534;margin-bottom:6px}
.nab-ticket-success-sub{font-size:13px;color:#15803d}
.nab-ticket-id{background:#fff;border-radius:8px;padding:8px 16px;display:inline-block;margin:12px 0;font-weight:700;color:var(--nab-brand);font-size:15px}

/* Ticket list */
.nab-ticket-item{background:var(--nab-surface);border:1px solid var(--nab-line);border-radius:var(--nab-radius);padding:18px 22px;box-shadow:var(--nab-shadow);margin-bottom:12px;border-left:4px solid var(--nab-line);transition:.15s;cursor:pointer}
.nab-ticket-item:hover{box-shadow:0 4px 20px rgba(0,0,0,.1);border-left-color:var(--nab-brand)}
.nab-ticket-item.open{border-left-color:var(--nab-brand)}
.nab-ticket-item.pending{border-left-color:#f59e0b}
.nab-ticket-item.resolved{border-left-color:#16a34a}
.nab-ticket-item.closed{border-left-color:var(--nab-text-3)}
.nab-ticket-row{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.nab-ticket-subject{font-size:14px;font-weight:700;color:var(--nab-text);margin-bottom:4px}
.nab-ticket-meta{font-size:12px;color:var(--nab-text-3)}
.nab-ticket-badge{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;flex-shrink:0;white-space:nowrap}
.nab-badge-open{background:#dbeafe;color:#1e40af}
.nab-badge-pending{background:#fef9c3;color:#854d0e}
.nab-badge-resolved{background:#dcfce7;color:#166534}
.nab-badge-closed{background:var(--nab-line-soft);color:var(--nab-text-2)}
.nab-tickets-empty{text-align:center;padding:48px 20px;color:var(--nab-text-3)}
.nab-tickets-empty-icon{font-size:48px;margin-bottom:12px}
.nab-tickets-loading{text-align:center;padding:32px;color:var(--nab-text-3);font-size:14px}

/* One ticket */
.nab-tv-back{background:none;border:none;color:var(--nab-brand);font-weight:700;font-size:13px;cursor:pointer;padding:0;margin-bottom:14px}
.nab-tv-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:16px}
.nab-tv-head h3{margin:0 0 4px}
.nab-tv-msg{border:1px solid var(--nab-line);border-radius:12px;padding:12px 16px;margin-bottom:12px;background:var(--nab-surface)}
.nab-tv-msg.team{background:#EAF2FA;border-color:#cfe0f1}
.nab-tv-meta{font-size:12px;color:var(--nab-text-3);margin-bottom:4px}
.nab-tv-meta b{color:var(--nab-text);font-size:13px;margin-right:6px}
.nab-tv-text{font-size:14px;line-height:1.6;white-space:pre-wrap;word-wrap:break-word;color:var(--nab-text)}
.nab-tv-note{font-size:13px;color:var(--nab-text-2);background:var(--nab-line-soft);border-radius:8px;padding:10px 14px;margin-top:8px}
.nab-attach{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:-4px 0 18px}
.nab-attach-btn{display:inline-flex;align-items:center;gap:6px;border:1.5px dashed var(--nab-line);border-radius:8px;padding:9px 14px;font-size:13px;font-weight:600;color:var(--nab-brand);cursor:pointer;background:#fff}
.nab-attach-btn:hover{border-color:var(--nab-brand)}
.nab-attach-hint{font-size:12px;color:var(--nab-text-3)}
.nab-attach-list{display:flex;flex-wrap:wrap;gap:6px;width:100%}
.nab-attach-chip{display:inline-flex;align-items:center;gap:4px;font-size:12px;background:#EAF2FA;border-radius:20px;padding:4px 4px 4px 10px;color:var(--nab-text)}
.nab-attach-chip button{border:none;background:none;cursor:pointer;color:var(--nab-text-2);font-size:15px;line-height:1;padding:0 6px}
.nab-tv-files{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.nab-tv-file{display:inline-flex;align-items:center;gap:8px;border:1px solid var(--nab-line);background:#fff;border-radius:8px;padding:7px 12px;font-size:13px;font-weight:600;color:var(--nab-brand);text-decoration:none;max-width:100%}
.nab-tv-file span{color:var(--nab-text-3);font-weight:500;font-size:12px;white-space:nowrap}
.nab-tv-file{box-sizing:border-box}
.nab-tv-file b{font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}
.nab-tv-thumb{display:block;border-radius:8px;overflow:hidden;border:1px solid var(--nab-line);line-height:0}
.nab-tv-thumb img{max-width:160px;max-height:120px;object-fit:cover}
.nab-ticket-new{display:inline-block;margin-left:8px;background:#EAF2FA;color:var(--nab-brand);font-size:11px;font-weight:700;padding:2px 8px;border-radius:20px}

/* Alert */
.nab-alert-error{background:#fee2e2;border-left:4px solid #c62828;padding:12px 16px;border-radius:8px;font-size:13px;color:#c62828;margin-bottom:16px;display:none}

@media(max-width:640px){
  .nab-sf-grid{grid-template-columns:1fr}
}
</style>
</head>
<body <?php body_class('nab-portal-body'); ?>>
<?php wp_body_open(); ?>

<div class="nab-portal-wrap">
  <?php nab_render_sidebar('support'); ?>

  <main class="nab-main">
    <header class="nab-topbar">
      <div class="nab-topbar-title"><?php echo nab_portal_icon( 'life-buoy', 20 ); ?> Support Center</div>
      <div class="nab-topbar-right">
        <?php if(function_exists('nab_render_notification_bell')) nab_render_notification_bell(); ?>
      </div>
    </header>

    <div class="nab-content">
      <div class="nab-support-wrap">

        <section class="nab-page-head">
          <div>
            <div class="nab-page-eyebrow">Member support</div>
            <h1 class="nab-page-title">How can we help?</h1>
            <p class="nab-page-sub">Send us a support request and our team will get back to you as soon as possible. You can also track your existing tickets here.</p>
          </div>
        </section>

        <!-- Tabs -->
        <div class="nab-support-tabs">
          <button class="nab-support-tab active" data-tab="new-ticket" type="button"><?php echo nab_portal_icon( 'plus', 15 ); ?> New ticket</button>
          <button class="nab-support-tab" data-tab="my-tickets" type="button"><?php echo nab_portal_icon( 'file-text', 15 ); ?> My tickets</button>
        </div>

        <!-- NEW TICKET TAB -->
        <div class="nab-support-pane active" id="tab-new-ticket">
          <div class="nab-support-card">
            <h3>Submit a Support Request</h3>
            <div class="nab-alert-error" id="nabSfError"></div>
            <div class="nab-ticket-success" id="nabSfSuccess">
              <div class="nab-ticket-success-icon"><?php echo nab_portal_icon( 'circle-check', 40 ); ?></div>
              <div class="nab-ticket-success-title">Your request has been sent</div>
              <div class="nab-ticket-id" id="nabSfTicketId"></div>
              <div class="nab-ticket-success-sub">Our team will reply within 1 to 2 business days. We'll email you when we do, and you can see the reply in My tickets.</div>
            </div>
            <form id="nabSupportForm">
              <div class="nab-sf-grid">
                <div class="nab-sf-row">
                  <label>First Name</label>
                  <input type="text" class="nab-sf-input" id="nabSfFirst" value="<?php echo esc_attr($first_name); ?>" required>
                </div>
                <div class="nab-sf-row">
                  <label>Last Name</label>
                  <input type="text" class="nab-sf-input" id="nabSfLast" value="<?php echo esc_attr($last_name); ?>" required>
                </div>
                <div class="nab-sf-row">
                  <label>Email Address</label>
                  <input type="email" class="nab-sf-input" id="nabSfEmail" value="<?php echo esc_attr($email); ?>" required>
                </div>
                <div class="nab-sf-row">
                  <label>Category</label>
                  <select class="nab-sf-input nab-sf-select" id="nabSfCategory" required>
                    <option value="">Select a category</option>
                    <?php foreach ( nab_support_categories() as $c ) : ?><option value="<?php echo esc_attr( $c ); ?>"><?php echo esc_html( $c ); ?></option><?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="nab-sf-row">
                <label>Subject</label>
                <input type="text" class="nab-sf-input" id="nabSfSubject" placeholder="Brief summary of your issue" required>
              </div>
              <div class="nab-sf-row">
                <label>Message</label>
                <textarea class="nab-sf-input nab-sf-textarea" id="nabSfMessage" placeholder="Please describe your issue in detail..." required></textarea>
              </div>
              <div class="nab-attach"><label class="nab-attach-btn"><?php echo nab_portal_icon( 'paperclip', 15 ); ?> Attach files<input type="file" id="nabSfFiles" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,.csv,.txt" hidden></label><span class="nab-attach-hint">Optional. PDF, photos or Word/Excel files, up to 5, 10 MB each. Please black out full card or account numbers.</span><div class="nab-attach-list" id="nabSfFilesList"></div></div>
              <button type="submit" class="nab-submit-btn" id="nabSfSubmit">Submit Ticket</button>
            </form>
          </div>
        </div>

        <!-- MY TICKETS TAB -->
        <div class="nab-support-pane" id="tab-my-tickets">
          <div class="nab-support-card">
            <h3>My Support Tickets</h3>
            <div id="nabTicketsList">
              <div class="nab-tickets-loading">Loading your tickets…</div>
            </div>
            <div id="nabTicketView" hidden>
              <button type="button" class="nab-tv-back" id="nabTvBack">&larr; All my tickets</button>
              <div class="nab-tv-head"><div><h3 id="nabTvSubject"></h3><div class="nab-ticket-meta" id="nabTvMeta"></div></div><span class="nab-ticket-badge" id="nabTvBadge"></span></div>
              <div id="nabTvThread"></div>
              <form id="nabTvReply">
                <div class="nab-sf-row" style="margin-top:8px"><label for="nabTvText">Your reply</label><textarea class="nab-sf-input nab-sf-textarea" id="nabTvText" placeholder="Write your message to our team"></textarea></div>
                <div class="nab-attach"><label class="nab-attach-btn"><?php echo nab_portal_icon( 'paperclip', 15 ); ?> Attach files<input type="file" id="nabTvFiles" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,.csv,.txt" hidden></label><span class="nab-attach-hint">Optional. PDF, photos or Word/Excel files, up to 5, 10 MB each. Please black out full card or account numbers.</span><div class="nab-attach-list" id="nabTvFilesList"></div></div>
                <div class="nab-alert-error" id="nabTvError"></div>
                <button type="submit" class="nab-submit-btn" id="nabTvSend">Send reply</button>
              </form>
              <div class="nab-tv-note" id="nabTvClosed" hidden>This ticket is closed. If you still need help, please open a new ticket.</div>
            </div>
          </div>
        </div>

      </div>
    </div>
  </main>
</div>

<script>
(function(){
var AJAX  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
var NONCE = <?php echo wp_json_encode( wp_create_nonce( 'nab_support_action' ) ); ?>;
var OPEN  = <?php echo (int) $open_num; ?>;
// Upload limits: each file, and all files of one message together (the server's own PHP limit).
var MAXF  = <?php echo (int) ( function_exists( 'nab_staff_ticket_file_max' ) ? nab_staff_ticket_file_max() : 10485760 ); ?>;
var MAXT  = <?php echo (int) ( wp_max_upload_size() ?: 10485760 ); ?>;
function mb(n){ return (Math.round(n / 104857.6) / 10) + ' MB'; }
// Fresh nonce in case the page was cached
fetch(AJAX + '?action=nab_get_nonce&type=nab_support_action', { credentials: 'same-origin' })
  .then(function(r){ return r.json(); }).then(function(d){ if (d.success && d.data.nonce) NONCE = d.data.nonce; }).catch(function(){});

function $(id){ return document.getElementById(id); }
function el(tag, cls, text){ var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
function call(action, data, files){
  var body = new FormData();
  Object.keys(data || {}).forEach(function(k){ body.append(k, data[k]); });
  (files || []).forEach(function(f){ body.append('files[]', f); });
  body.append('action', action); body.append('nonce', NONCE);
  return fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: body })
    .then(function(r){ return r.json(); }, function(){ throw new Error('Connection problem. Please check your internet and try again.'); })
    .then(function(j){ if (j && j.success) return j.data; throw new Error((j && j.data && j.data.message) || 'Something went wrong. Please try again.'); });
}
// Files picked for a message (the server checks again)
function picker(inputId){
  var input = $(inputId), list = $(inputId + 'List'), picked = [], api = {};
  function draw(){
    list.textContent = '';
    picked.forEach(function(f, i){
      var c = el('span', 'nab-attach-chip', f.name), x = el('button', null, '\u00d7');
      x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + f.name);
      x.addEventListener('click', function(){ picked.splice(i, 1); draw(); });
      c.appendChild(x); list.appendChild(c);
    });
  }
  input.addEventListener('change', function(){
    var all = picked.concat(Array.prototype.slice.call(input.files)); input.value = '';
    api.error = '';
    if (all.length > 5) api.error = 'Please attach up to 5 files at a time.';
    var total = 0;
    all.forEach(function(f){ total += f.size; if (!api.error && f.size > MAXF) api.error = '"' + f.name + '" is bigger than ' + mb(MAXF) + '. Please send a smaller file or a photo of the page that matters.'; });
    if (!api.error && total > MAXT - 65536) api.error = 'Together these files are bigger than ' + mb(MAXT) + '. Please send fewer or smaller files, and the rest in another reply.';
    if (api.error && api.onError) { api.onError(api.error); return; }
    picked = all; draw(); if (api.onOk) api.onOk();
  });
  api.files = function(){ return picked.slice(); };
  api.clear = function(){ picked = []; draw(); };
  return api;
}
var newFiles = picker('nabSfFiles'), replyFiles = picker('nabTvFiles');
newFiles.onError = function(m){ var e = $('nabSfError'); e.textContent = m; e.style.display = 'block'; };
replyFiles.onError = function(m){ var e = $('nabTvError'); e.textContent = m; e.style.display = 'block'; };
newFiles.onOk = function(){ $('nabSfError').style.display = 'none'; };
replyFiles.onOk = function(){ $('nabTvError').style.display = 'none'; };
function fileLinks(files){
  var wrap = el('div', 'nab-tv-files');
  files.forEach(function(f){
    var a = el('a', f.image ? 'nab-tv-thumb' : 'nab-tv-file'); a.href = f.url; a.target = '_blank'; a.rel = 'noopener';
    if (f.image) { var img = new Image(); img.src = f.url; img.alt = f.name; img.loading = 'lazy'; a.title = f.name; a.appendChild(img); }
    else { a.appendChild(el('b', null, f.name)); a.appendChild(el('span', null, f.size)); }
    wrap.appendChild(a);
  });
  return wrap;
}
var BADGE = { open: 'nab-badge-open', pending: 'nab-badge-pending', resolved: 'nab-badge-resolved', closed: 'nab-badge-closed' };

// Tabs
function showTab(name){
  document.querySelectorAll('.nab-support-tab').forEach(function(b){ b.classList.toggle('active', b.dataset.tab === name); });
  document.querySelectorAll('.nab-support-pane').forEach(function(p){ p.classList.toggle('active', p.id === 'tab-' + name); });
}
document.querySelectorAll('.nab-support-tab').forEach(function(btn){
  btn.addEventListener('click', function(){ showTab(btn.dataset.tab); if (btn.dataset.tab === 'my-tickets') loadTickets(); });
});

// New ticket
$('nabSupportForm').addEventListener('submit', function(e){
  e.preventDefault();
  var btn = $('nabSfSubmit'), err = $('nabSfError');
  var f = { first: $('nabSfFirst').value.trim(), last: $('nabSfLast').value.trim(), email: $('nabSfEmail').value.trim(), category: $('nabSfCategory').value, subject: $('nabSfSubject').value.trim(), message: $('nabSfMessage').value.trim() };
  err.style.display = 'none';
  if (!f.first || !f.email || !f.category || !f.subject || !f.message) { err.textContent = 'Please fill in all fields.'; err.style.display = 'block'; return; }
  btn.disabled = true; btn.textContent = 'Sending…';
  call('nab_support_submit', f, newFiles.files()).then(function(d){
    newFiles.clear();
    $('nabSupportForm').style.display = 'none';
    $('nabSfTicketId').textContent = d.ticket_id ? 'Ticket #' + d.ticket_id : (d.message || 'Request sent');
    $('nabSfSuccess').style.display = 'block';
  }).catch(function(er){
    err.textContent = er.message; err.style.display = 'block'; btn.disabled = false; btn.textContent = 'Submit Ticket';
  });
});

// My tickets
function loadTickets(){
  var list = $('nabTicketsList'); list.hidden = false; $('nabTicketView').hidden = true;
  list.textContent = ''; list.appendChild(el('div', 'nab-tickets-loading', 'Loading your tickets…'));
  call('nab_support_tickets').then(function(d){
    list.textContent = '';
    if (!d.tickets.length) {
      var em = el('div', 'nab-tickets-empty'); em.appendChild(el('div', null, 'No tickets yet')).style.cssText = 'font-weight:700;color:#64748b;margin-bottom:6px';
      em.appendChild(el('div', null, 'Send us a request in the New ticket tab and we\'ll get back to you.')).style.fontSize = '13px';
      list.appendChild(em); return;
    }
    d.tickets.forEach(function(t){
      var item = el('div', 'nab-ticket-item ' + t.status); item.tabIndex = 0; item.setAttribute('role', 'button');
      var row = el('div', 'nab-ticket-row'), left = el('div');
      var subj = el('div', 'nab-ticket-subject', t.subject);
      if (t.replied && t.status !== 'closed') subj.appendChild(el('span', 'nab-ticket-new', 'New reply'));
      left.appendChild(subj); left.appendChild(el('div', 'nab-ticket-meta', 'Ticket #' + t.num + '  ·  ' + t.created));
      row.appendChild(left); row.appendChild(el('span', 'nab-ticket-badge ' + (BADGE[t.status] || ''), t.label));
      item.appendChild(row);
      var open = function(){ openTicket(t.num); };
      item.addEventListener('click', open); item.addEventListener('keydown', function(e){ if (e.key === 'Enter') open(); });
      list.appendChild(item);
    });
  }).catch(function(er){
    list.textContent = ''; list.appendChild(el('div', 'nab-tickets-empty', er.message));
  });
}
var current = 0;
function renderTicket(t){
  current = t.num;
  $('nabTvSubject').textContent = t.subject;
  $('nabTvMeta').textContent = 'Ticket #' + t.num + '  ·  Opened ' + t.created;
  var b = $('nabTvBadge'); b.textContent = t.label; b.className = 'nab-ticket-badge ' + (BADGE[t.status] || '');
  var th = $('nabTvThread'); th.textContent = '';
  t.thread.forEach(function(m){
    var box = el('div', 'nab-tv-msg' + (m.mine ? '' : ' team')), meta = el('div', 'nab-tv-meta');
    meta.appendChild(el('b', null, m.from)); meta.appendChild(document.createTextNode(m.when));
    box.appendChild(meta); if (m.text) box.appendChild(el('div', 'nab-tv-text', m.text));
    if (m.files && m.files.length) box.appendChild(fileLinks(m.files));
    th.appendChild(box);
  });
  $('nabTvReply').hidden = !t.canReply; $('nabTvClosed').hidden = t.canReply;
  $('nabTvText').placeholder = t.status === 'resolved' ? 'Still need help? Write here and the ticket opens again.' : 'Write your message to our team';
}
function openTicket(num){
  $('nabTicketsList').hidden = true; $('nabTicketView').hidden = false; $('nabTvThread').textContent = 'Loading…';
  $('nabTvError').style.display = 'none';
  call('nab_support_ticket', { num: num }).then(function(d){ renderTicket(d.ticket); })
    .catch(function(er){ $('nabTvThread').textContent = er.message; $('nabTvReply').hidden = true; });
}
$('nabTvBack').addEventListener('click', loadTickets);
$('nabTvReply').addEventListener('submit', function(e){
  e.preventDefault();
  var text = $('nabTvText').value.trim(), btn = $('nabTvSend'), err = $('nabTvError');
  err.style.display = 'none';
  if (!text && !replyFiles.files().length) { err.textContent = 'Please write your message.'; err.style.display = 'block'; return; }
  btn.disabled = true; btn.textContent = 'Sending…';
  call('nab_support_reply', { num: current, text: text }, replyFiles.files()).then(function(d){ $('nabTvText').value = ''; replyFiles.clear(); renderTicket(d.ticket); })
    .catch(function(er){ err.textContent = er.message; err.style.display = 'block'; })
    .then(function(){ btn.disabled = false; btn.textContent = 'Send reply'; });
});

// Link from an email: ?ticket=1001
if (OPEN) { showTab('my-tickets'); openTicket(OPEN); }
})();
</script>

<?php nab_portal_footer_js(); ?>
<?php wp_footer(); ?>
</body>
</html>
