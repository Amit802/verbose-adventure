<?php
/** One ticket: the conversation, reply or internal note (with an AI suggestion), member details and ticket settings. */
if ( ! defined( 'ABSPATH' ) ) exit;
$p = nab_staff_ticket_by_num( absint( $_GET['t'] ?? 0 ) );
if ( ! $p ) : ?>
<section class="screen">
  <div class="crumb"><a href="<?php echo esc_url( nab_staff_url( 'tickets' ) ); ?>">Tickets</a></div>
  <div class="card"><p class="empty-note">This ticket doesn't exist or was deleted. <a class="link" href="<?php echo esc_url( nab_staff_url( 'tickets' ) ); ?>">Back to tickets</a></p></div>
</section>
<?php return; endif;

$t       = nab_staff_ticket_full( $p );
$profile = $t['member'] ? nab_staff_member_profile( $t['member'] ) : null;
$earlier = array_values( array_filter( nab_staff_member_ticket_list( $t['member'], $t['email'] ), function ( $x ) use ( $t ) { return $x['id'] !== $t['id']; } ) );
$team    = array_map( function ( $x ) { return [ 'id' => $x['id'], 'name' => $x['me'] ? $x['name'] . ' (you)' : $x['name'] ]; }, function_exists( 'nab_staff_team' ) ? nab_staff_team() : [] );
$sources = [ 'portal' => 'From the member portal', 'collection' => 'Collection Assistance request', 'staff' => 'Logged by the team' ];
?>
<section class="screen" id="s-ticket">
  <div class="crumb"><a href="<?php echo esc_url( nab_staff_url( 'tickets' ) ); ?>">Tickets</a> <span>/</span> #<?php echo (int) $t['num']; ?></div>
  <div class="head head-row" style="margin-bottom:14px">
    <div>
      <div class="title" style="font-size:22px"><?php echo esc_html( $t['subject'] ); ?></div>
      <div class="row" style="margin-top:6px"><span class="badge <?php echo esc_attr( $t['tone'] ); ?>" id="tStatusBadge"><?php echo esc_html( $t['statusLabel'] ); ?></span><span class="tag" id="tTopicTag"><?php echo esc_html( $t['category'] ); ?></span><span class="muted" style="font-size:12.5px"><?php echo esc_html( $sources[ $t['source'] ] ?? '' ); ?> · <?php echo esc_html( $t['created'] ); ?></span></div>
    </div>
    <div class="row">
      <button class="btn primary" type="button" id="tTake" <?php echo $t['assignee'] === get_current_user_id() ? 'hidden' : ''; ?>>Assign to me</button>
      <button class="btn" type="button" id="tResolve" <?php echo in_array( $t['status'], [ 'resolved', 'closed' ], true ) ? 'hidden' : ''; ?>>Mark resolved</button>
    </div>
  </div>

  <div class="tgrid">
    <div>
      <div class="card thread" id="tThread"></div>

      <div class="card composer">
        <div class="tabs" id="tTabs"><button class="tab on" type="button" data-mode="reply">Reply to member</button><button class="tab" type="button" data-mode="note">Internal note</button></div>
        <div class="ai-box" id="tAi" hidden>
          <div class="ai-head"><?php echo nab_staff_icon( 'spark', 16 ); ?><b>AI suggestion</b><span id="tAiSrc"></span></div>
          <p class="ai-sum" id="tAiSum"></p>
          <div class="notice-bar" id="tAiNot" hidden>Our documents don't cover this, so the suggestion says the team will look into it. Check with your manager before sending.</div>
          <div class="row" id="tTones"><button class="btn small" type="button" data-tone="short">Shorter</button><button class="btn small" type="button" data-tone="friendly">Friendlier</button><button class="btn small" type="button" data-tone="formal">More formal</button></div>
        </div>
        <div class="err-box" id="tErr" hidden></div>
        <textarea class="in" id="tText" placeholder="Write your reply to <?php echo esc_attr( strtok( $t['name'], ' ' ) ?: 'the member' ); ?>"></textarea>
        <div class="attach-row"><label class="btn small attach-btn"><?php echo nab_staff_icon( 'clip', 15 ); ?>Attach files<input type="file" id="tFiles" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,.csv,.txt" hidden></label><span class="attach-list" id="tFileList"></span></div>
        <div class="row" style="justify-content:space-between;margin-top:12px">
          <div class="row">
            <button class="btn" type="button" id="tSuggest"><?php echo nab_staff_icon( 'spark', 16 ); ?>Suggest a reply</button>
            <select class="in sm" id="tAfter" style="width:auto" aria-label="Status after sending"><option value="pending">After sending: Waiting on member</option><option value="resolved">After sending: Resolved</option><option value="open">After sending: Keep open</option></select>
          </div>
          <button class="btn primary" type="button" id="tSend">Send reply</button>
        </div>
        <p class="form-msg" id="tMsg" role="status"></p>
        <div class="safe" id="tSafe"><?php echo nab_staff_icon( 'clock', 14 ); ?><?php echo esc_html( strtok( $t['name'], ' ' ) ?: 'The member' ); ?> gets your reply by email and sees it in their portal under Support Center.</div>
      </div>
    </div>

    <aside class="tside">
      <div class="card">
        <div class="ph" style="margin-bottom:12px"><div class="av"><?php echo esc_html( nab_staff_initials( $t['name'] ) ); ?></div><div><b><?php echo esc_html( $t['name'] ); ?></b><span><?php echo esc_html( $t['email'] ); ?></span></div></div>
        <?php if ( $profile ) : ?>
        <dl class="kv">
          <dt>Member ID</dt><dd><?php echo esc_html( $profile['memberId'] ?: '-' ); ?></dd>
          <dt>Membership</dt><dd><span class="badge <?php echo esc_attr( $profile['tone'] ); ?>"><?php echo esc_html( $profile['membership'] ); ?></span></dd>
          <dt>Portal access</dt><dd><?php echo esc_html( $profile['access'] ); ?></dd>
          <dt>Member since</dt><dd><?php echo esc_html( $profile['since'] ?: '-' ); ?></dd>
          <dt>Last login</dt><dd><?php echo esc_html( $profile['lastLogin'] ?: 'Never' ); ?></dd>
        </dl>
        <a class="link" style="display:inline-block;margin-top:12px" href="<?php echo esc_url( add_query_arg( 'q', $t['email'], nab_staff_url( 'lookup' ) ) ); ?>">Open full profile</a>
        <?php else : ?>
        <p class="hint" style="margin:0">No member account uses this email.</p>
        <?php endif; ?>
      </div>
      <div class="card">
        <h2 style="margin-bottom:12px">Ticket details</h2>
        <label class="f">Assigned to<select class="in sm" data-field="assignee"><option value="0">Nobody</option><?php foreach ( $team as $m ) : ?><option value="<?php echo (int) $m['id']; ?>"<?php selected( $m['id'], $t['assignee'] ); ?>><?php echo esc_html( $m['name'] ); ?></option><?php endforeach; ?></select></label>
        <p class="hint" style="margin:-6px 0 12px">The new person gets an email.</p>
        <label class="f">Status<select class="in sm" data-field="status"><?php foreach ( nab_staff_ticket_statuses() as $k => $s ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $k, $t['status'] ); ?>><?php echo esc_html( $s[0] ); ?></option><?php endforeach; ?></select></label>
        <label class="f">Priority<select class="in sm" data-field="priority"><?php foreach ( nab_staff_ticket_priorities() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $k, $t['priority'] ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label>
        <label class="f" style="margin-bottom:0">Topic<select class="in sm" data-field="category"><?php foreach ( nab_staff_ticket_categories() as $c ) : ?><option<?php selected( $c, $t['category'] ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?></select></label>
        <?php if ( nab_staff_can( 'manage' ) ) : ?><p style="margin:14px 0 0"><button class="linkbtn danger" type="button" id="tDelete">Delete ticket</button></p><?php endif; ?>
      </div>
      <div class="card">
        <h2 style="margin-bottom:6px">Earlier tickets</h2>
        <?php if ( ! $earlier ) : ?><p class="hint" style="margin:0">None.</p><?php else : ?>
        <ul class="list">
          <?php foreach ( array_slice( $earlier, 0, 6 ) as $e ) : ?>
          <li><div><a class="plain" href="<?php echo esc_url( add_query_arg( 't', $e['num'], nab_staff_url( 'ticket' ) ) ); ?>"><?php echo esc_html( $e['subject'] ); ?></a><small>#<?php echo (int) $e['num']; ?> · <?php echo esc_html( $e['created'] ); ?></small></div><span class="badge <?php echo esc_attr( $e['tone'] ); ?>"><?php echo esc_html( $e['statusLabel'] ); ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</section>
<script>window.NABSTAFF_TICKET=<?php echo wp_json_encode( [ 'ticket' => $t, 'me' => get_current_user_id(), 'listUrl' => nab_staff_url( 'tickets' ) ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;</script>
