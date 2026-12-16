<?php
/** Tickets inbox: members' requests from the member portal, and tickets staff log for calls and emails. */
if ( ! defined( 'ABSPATH' ) ) exit;
$views = nab_staff_ticket_views();
$view  = sanitize_key( $_GET['view'] ?? '' );
$q     = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
$page  = max( 1, absint( $_GET['pg'] ?? 1 ) );
if ( ! isset( $views[ $view ] ) ) $view = nab_staff_ticket_count( 'mine' ) ? 'mine' : 'open';
$list  = nab_staff_tickets( $view, $q, $page );
$link  = function ( $args ) use ( $view, $q ) { return add_query_arg( array_filter( $args + [ 'view' => $view, 'q' => $q ] ), nab_staff_url( 'tickets' ) ); };
$new   = ! empty( $_GET['new'] );
$email = sanitize_email( wp_unslash( $_GET['email'] ?? '' ) );
?>
<section class="screen" id="s-tickets">
  <div class="head head-row">
    <div>
      <div class="eyebrow">Tickets</div>
      <div class="title">Member requests</div>
      <p class="sub">Requests from the member portal land here. Take one from Unassigned, reply, and the member gets your answer by email and in their Support Center.</p>
    </div>
    <button class="btn primary" type="button" id="newTicket"><?php echo nab_staff_icon( 'plus', 16 ); ?>New ticket</button>
  </div>

  <form class="card new-topic" id="newTicketBox" <?php echo $new ? '' : 'hidden'; ?> autocomplete="off">
    <h2>Log a ticket for a member</h2>
    <p class="hint" style="margin-top:-8px">For a phone call or an email. The member gets an email that we've opened a request.</p>
    <div class="team-form" style="grid-template-columns:1.3fr 1fr">
      <label class="f">Member's email<input class="in" type="email" name="email" maxlength="100" required value="<?php echo esc_attr( $email ); ?>"></label>
      <label class="f">Name <span style="font-weight:500;color:var(--text-3)">(if they have no account)</span><input class="in" name="name" maxlength="120"></label>
    </div>
    <label class="f">Subject<input class="in" name="subject" maxlength="180" required placeholder="What it's about"></label>
    <div class="team-form" style="grid-template-columns:1fr 1fr">
      <label class="f">Topic<select class="in" name="category"><?php foreach ( nab_staff_ticket_categories() as $c ) : ?><option<?php selected( $c, 'General Inquiry' ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?></select></label>
      <label class="f">Priority<select class="in" name="priority"><?php foreach ( nab_staff_ticket_priorities() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $k, 'normal' ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label>
    </div>
    <label class="f">What the member asked<textarea class="in" name="message" maxlength="20000" style="min-height:110px" required></textarea></label>
    <label class="f">Files (optional, up to 5, 10 MB each)<input class="in" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,.csv,.txt"></label>
    <label class="check"><input type="checkbox" name="mine" value="1" checked> Assign to me</label>
    <div class="row" style="margin-top:12px"><button class="btn primary" type="submit">Create ticket</button><button class="btn" type="button" id="cancelTicket">Cancel</button><span class="form-msg" id="newTicketMsg" role="status"></span></div>
  </form>

  <div class="card" style="padding:0">
    <div class="filters">
      <div class="chips">
        <?php foreach ( $views as $k => $v ) : $n = $k === 'all' || $k === 'done' ? 0 : nab_staff_ticket_count( $k ); ?>
        <a class="chip<?php echo $k === $view ? ' on' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( [ 'view' => $k, 'q' => $q ] ), nab_staff_url( 'tickets' ) ) ); ?>"><?php echo esc_html( $v[0] ); ?><?php if ( $n ) : ?> <span><?php echo (int) $n; ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </div>
      <form class="filter-right" method="get" action="<?php echo esc_url( nab_staff_url( 'tickets' ) ); ?>">
        <input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
        <input class="in sm" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Ticket number, email or words" aria-label="Search tickets">
        <?php if ( $q !== '' ) : ?><a class="linkbtn" href="<?php echo esc_url( add_query_arg( 'view', $view, nab_staff_url( 'tickets' ) ) ); ?>">Clear</a><?php endif; ?>
      </form>
    </div>
    <?php if ( ! $list['rows'] ) : ?>
      <p class="empty-note" style="padding:28px 22px"><?php echo $q !== '' ? 'No tickets match "' . esc_html( $q ) . '".' : ( $view === 'mine' ? 'No open tickets assigned to you.' : ( $view === 'unassigned' ? 'Nothing waiting. Every open ticket has someone on it.' : 'No tickets here.' ) ); ?></p>
    <?php else : ?>
    <table class="ttable" id="ticketTable">
      <thead><tr><th>Ticket</th><th>Member</th><th>Topic</th><th>Status</th><th>Priority</th><th>Assigned</th><th>Updated</th></tr></thead>
      <tbody>
      <?php foreach ( $list['rows'] as $t ) : $url = add_query_arg( 't', $t['num'], nab_staff_url( 'ticket' ) ); ?>
        <tr data-id="<?php echo (int) $t['id']; ?>" data-url="<?php echo esc_url( $url ); ?>">
          <td><a href="<?php echo esc_url( $url ); ?>"><span class="tid">#<?php echo (int) $t['num']; ?></span><b><?php echo esc_html( $t['subject'] ); ?></b></a></td>
          <td><?php echo esc_html( $t['name'] ); ?></td>
          <td><span class="tag"><?php echo esc_html( $t['category'] ); ?></span></td>
          <td><span class="badge <?php echo esc_attr( $t['tone'] ); ?>"><?php echo esc_html( $t['statusLabel'] ); ?></span></td>
          <td><span class="prio-t <?php echo esc_attr( $t['priority'] ); ?>"><?php echo esc_html( $t['priorityLabel'] ); ?></span></td>
          <td><?php if ( ! $t['assignee'] && in_array( $t['status'], [ 'open', 'pending' ], true ) ) : ?><button class="btn small take" type="button" data-take="<?php echo (int) $t['id']; ?>">Take it</button><?php elseif ( $t['assignee'] ) : ?><span class="who"><span class="av xs"><?php echo esc_html( nab_staff_initials( $t['assigneeName'] ) ); ?></span><?php echo esc_html( $t['assigneeName'] ); ?></span><?php else : ?><span class="muted">Nobody</span><?php endif; ?></td>
          <td class="<?php echo $t['late'] ? 'late' : 'muted'; ?>"><?php echo esc_html( $t['updated'] ); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
    <?php if ( $page > 1 || $list['more'] ) : ?>
    <div class="row" style="padding:14px 18px;justify-content:space-between">
      <span><?php if ( $page > 1 ) : ?><a class="btn small" href="<?php echo esc_url( $link( [ 'pg' => $page - 1 ] ) ); ?>">Newer</a><?php endif; ?></span>
      <span><?php if ( $list['more'] ) : ?><a class="btn small" href="<?php echo esc_url( $link( [ 'pg' => $page + 1 ] ) ); ?>">Older</a><?php endif; ?></span>
    </div>
    <?php endif; ?>
  </div>
</section>
