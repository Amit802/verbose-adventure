<?php
/**
 * Template Name: NAB Support Center
 * Ticket submission and tracking. v1.27.0: tickets are saved in our own ticket
 * system (inc/tickets.php) and answered by the team in the Staff Portal; members
 * read the replies and answer under My tickets.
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

/* v1.27.0 ticket threads */
.nab-ticket-item{cursor:pointer}
.nab-ticket-item.is-open{cursor:default}
.nab-ticket-cat{font-size:12px;color:var(--nab-text-3)}
.nab-ticket-thread{display:none;margin-top:14px;border-top:1px solid var(--nab-line);padding-top:14px}
.nab-ticket-item.is-open .nab-ticket-thread{display:block}
.nab-tmsg{border:1px solid var(--nab-line);border-radius:12px;padding:12px 14px;margin-bottom:10px;background:#fff}
.nab-tmsg.staff{background:#F2F7FC;border-color:#D6E6F5}
.nab-tmsg-who{font-size:12.5px;font-weight:700;color:var(--nab-text);display:flex;justify-content:space-between;gap:10px;margin-bottom:6px}
.nab-tmsg-who span{font-weight:500;color:var(--nab-text-3)}
.nab-tmsg-text{font-size:14px;line-height:1.55;color:var(--nab-text-2);white-space:pre-wrap;word-wrap:break-word}
.nab-treply textarea{min-height:90px}
.nab-treply-row{display:flex;gap:10px;align-items:center;margin-top:10px;flex-wrap:wrap}
.nab-treply-msg{font-size:13px;font-weight:600}
.nab-treply-msg.ok{color:var(--nab-good)}.nab-treply-msg.bad{color:var(--nab-bad)}
.nab-ticket-toggle{font-size:12.5px;font-weight:600;color:var(--nab-brand);margin-top:6px}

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
              <div class="nab-ticket-success-title">Ticket Submitted Successfully!</div>
              <div class="nab-ticket-id" id="nabSfTicketId"></div>
              <div class="nab-ticket-success-sub">Our team will respond within 1-2 business days. You can track this ticket in the My Tickets tab.</div>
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
                    <option value="Cancellation">Cancellation</option>
                    <option value="Refund">Refund</option>
                    <option value="Technical Concern">Technical Concern</option>
                    <option value="Billing Issue">Billing Issue</option>
                    <option value="Dispute Query">Dispute Query</option>
                    <option value="Credit Report Question">Credit Report Question</option>
                    <option value="Membership Access">Membership Access</option>
                    <option value="General Inquiry">General Inquiry</option>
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
          </div>
        </div>

      </div>
    </div>
  </main>
</div>

<script>
(function(){
var AJAX    = '<?php echo admin_url("admin-ajax.php"); ?>';
var NONCE   = '<?php echo wp_create_nonce("nab_freshdesk_action"); ?>';
// Refresh nonce dynamically in case page was cached
fetch('<?php echo admin_url("admin-ajax.php"); ?>?action=nab_get_nonce&type=nab_freshdesk_action')
  .then(function(r){return r.json();})
  .then(function(d){if(d.success && d.data.nonce) NONCE = d.data.nonce;})
  .catch(function(){});

// Clear any stale validation errors on page load
window.addEventListener('load', function(){
  var err = document.getElementById('nabSfError');
  if(err){ err.style.display='none'; err.textContent=''; }
});

// Tab switching
document.querySelectorAll('.nab-support-tab').forEach(function(btn){
  btn.addEventListener('click', function(){
    document.querySelectorAll('.nab-support-tab').forEach(function(b){b.classList.remove('active');});
    document.querySelectorAll('.nab-support-pane').forEach(function(p){p.classList.remove('active');});
    btn.classList.add('active');
    var pane = document.getElementById('tab-'+btn.dataset.tab);
    if(pane){ pane.classList.add('active'); }
    if(btn.dataset.tab === 'my-tickets') loadTickets();
  });
});

// Submit form
document.getElementById('nabSupportForm').addEventListener('submit', function(e){
  e.preventDefault();
  var btn    = document.getElementById('nabSfSubmit');
  var err    = document.getElementById('nabSfError');
  var suc    = document.getElementById('nabSfSuccess');
  var first  = document.getElementById('nabSfFirst').value.trim();
  var last   = document.getElementById('nabSfLast').value.trim();
  var email  = document.getElementById('nabSfEmail').value.trim();
  var cat    = document.getElementById('nabSfCategory').value;
  var subj   = document.getElementById('nabSfSubject').value.trim();
  var msg    = document.getElementById('nabSfMessage').value.trim();

  err.style.display='none';
  if(!first||!last||!email||!cat||!subj||!msg){
    err.textContent='Please fill in all fields.';
    err.style.display='block';
    return;
  }

  btn.disabled=true;btn.textContent='Submitting…';

  fetch(AJAX,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'action=nab_freshdesk_submit&nonce='+NONCE+
      '&first='+encodeURIComponent(first)+
      '&last='+encodeURIComponent(last)+
      '&email='+encodeURIComponent(email)+
      '&category='+encodeURIComponent(cat)+
      '&subject='+encodeURIComponent(subj)+
      '&message='+encodeURIComponent(msg)
  })
  .then(function(r){return r.json();})
  .then(function(data){
    if(data.success){
      document.getElementById('nabSupportForm').style.display='none';
      document.getElementById('nabSfTicketId').textContent='Ticket #'+data.data.ticket_id;
      suc.style.display='block';
      if(typeof nab_add_auto_notification==='function'){
        // handled server side
      }
    } else {
      err.textContent = data.data.message || 'Something went wrong. Please try again.';
      err.style.display='block';
      btn.disabled=false;btn.textContent='Submit Ticket';
    }
  })
  .catch(function(){
    err.textContent='Connection error. Please try again.';
    err.style.display='block';
    btn.disabled=false;btn.textContent='Submit Ticket';
  });
});

// Load tickets (our own ticket system, v1.27.0)
var BADGE = { open:'nab-badge-open', waiting:'nab-badge-pending', closed:'nab-badge-closed' };
var openId = 0;
function loadTickets(){
  var list = document.getElementById('nabTicketsList');
  if(!list.children.length || !openId) list.innerHTML='<div class="nab-tickets-loading">Loading your tickets…</div>';
  fetch(AJAX,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'action=nab_freshdesk_tickets&nonce='+NONCE
  })
  .then(function(r){return r.json();})
  .then(function(data){
    if(data.success && data.data.tickets && data.data.tickets.length){
      list.innerHTML='';
      data.data.tickets.forEach(function(t){ list.appendChild(ticketItem(t)); });
    } else if(data.success){
      list.innerHTML='<div class="nab-tickets-empty"><div class="nab-tickets-empty-icon"></div><div style="font-weight:700;color:#64748b;margin-bottom:6px">No tickets yet</div><div style="font-size:13px">Submit a request using the New Ticket tab and we\'ll get back to you shortly.</div></div>';
    } else {
      list.innerHTML='<div class="nab-tickets-empty"><div style="font-weight:700;color:#64748b;margin-bottom:6px">Could not load tickets</div><div style="font-size:13px">'+escH((data.data&&data.data.message)||'Please try again shortly.')+'</div></div>';
    }
  })
  .catch(function(){
    list.innerHTML='<div class="nab-tickets-empty"><div style="font-size:13px;color:#94a3b8">Connection error. Please refresh the page.</div></div>';
  });
}
function mk(tag, cls, text){ var e=document.createElement(tag); if(cls) e.className=cls; if(text!=null) e.textContent=text; return e; }
function ticketItem(t){
  var item = mk('div','nab-ticket-item '+(t.status==='closed'?'closed':(t.status==='waiting'?'pending':'open'))+(openId===t.id?' is-open':''));
  item.dataset.id = t.id;
  var row = mk('div','nab-ticket-row'), left = mk('div');
  left.appendChild(mk('div','nab-ticket-subject',t.subject));
  left.appendChild(mk('div','nab-ticket-meta','Ticket #'+t.no+'  ·  '+t.created+(t.category?'  ·  '+t.category:'')));
  var staffCount = t.messages.filter(function(m){ return m.role==='staff'; }).length;
  left.appendChild(mk('div','nab-ticket-toggle', openId===t.id ? 'Hide conversation' : (staffCount ? 'Read our reply ('+t.messages.length+' messages)' : 'View your message')));
  row.appendChild(left);
  row.appendChild(mk('span','nab-ticket-badge '+(BADGE[t.status]||'nab-badge-open'),t.label));
  item.appendChild(row);
  var thread = mk('div','nab-ticket-thread');
  t.messages.forEach(function(m){
    var box = mk('div','nab-tmsg '+m.role), who = mk('div','nab-tmsg-who');
    who.appendChild(document.createTextNode(m.who)); who.appendChild(mk('span','',m.when));
    box.appendChild(who); box.appendChild(mk('div','nab-tmsg-text',m.text)); thread.appendChild(box);
  });
  var form = mk('form','nab-treply'), ta = mk('textarea','nab-sf-input nab-sf-textarea');
  ta.placeholder = t.status==='closed' ? 'This ticket is closed. Write here to reopen it.' : 'Write a reply to our team'; ta.setAttribute('aria-label','Your reply');
  var rowB = mk('div','nab-treply-row'), btn = mk('button','nab-submit-btn','Send reply'), msg = mk('span','nab-treply-msg');
  btn.type='submit'; rowB.appendChild(btn); rowB.appendChild(msg); form.appendChild(ta); form.appendChild(rowB);
  form.addEventListener('submit', function(e){
    e.preventDefault(); var text = ta.value.trim();
    if(!text){ msg.textContent='Please write a message.'; msg.className='nab-treply-msg bad'; return; }
    btn.disabled=true; btn.textContent='Sending…'; msg.textContent='';
    fetch(AJAX,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:'action=nab_ticket_member_reply&nonce='+NONCE+'&id='+t.id+'&message='+encodeURIComponent(text)})
    .then(function(r){return r.json();})
    .then(function(d){
      if(d.success){ openId = t.id; var fresh = ticketItem(d.data.ticket); item.parentNode.replaceChild(fresh, item); var m2 = fresh.querySelector('.nab-treply-msg'); if(m2){ m2.textContent='Sent. Our team will reply soon.'; m2.className='nab-treply-msg ok'; } }
      else { msg.textContent=(d.data&&d.data.message)||'Could not send. Please try again.'; msg.className='nab-treply-msg bad'; btn.disabled=false; btn.textContent='Send reply'; }
    })
    .catch(function(){ msg.textContent='Connection error. Please try again.'; msg.className='nab-treply-msg bad'; btn.disabled=false; btn.textContent='Send reply'; });
  });
  thread.appendChild(form); item.appendChild(thread);
  row.addEventListener('click', function(){
    openId = openId===t.id ? 0 : t.id;
    document.querySelectorAll('#nabTicketsList .nab-ticket-item').forEach(function(x){ x.classList.toggle('is-open', +x.dataset.id===openId); var tg=x.querySelector('.nab-ticket-toggle'); if(tg && +x.dataset.id===openId) tg.textContent='Hide conversation'; });
    if(openId!==t.id){ var tg=item.querySelector('.nab-ticket-toggle'); if(tg) tg.textContent= staffCount ? 'Read our reply ('+t.messages.length+' messages)' : 'View your message'; }
  });
  return item;
}

function escH(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
})();
</script>

<?php nab_portal_footer_js(); ?>
<?php wp_footer(); ?>
</body>
</html>
