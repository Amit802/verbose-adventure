<?php
/** Tickets: member support tickets. The list and the open ticket are drawn by staff.js from the data below. */
if ( ! defined( 'ABSPATH' ) ) exit;
$ready = function_exists( 'nab_staff_tickets_ready' ) && nab_staff_tickets_ready();
?>
<section class="screen" id="s-tickets">
  <div class="head">
    <div class="eyebrow">Tickets</div>
    <div class="title">Member tickets</div>
    <p class="sub">Tickets members send from the Support Center and Collection Assistance. Replies go to the member by email and show in their portal.</p>
  </div>
  <?php if ( ! $ready ) : ?>
  <div class="card"><p class="empty-note">Tickets need the NAB Member Portal plugin to be active.</p></div>
  <?php else : ?>
  <div class="tk-bar">
    <div class="chips" id="tkFilter" role="group" aria-label="Show tickets">
      <button class="chip on" type="button" data-status="open">Open <span id="tkCountOpen"></span></button>
      <button class="chip" type="button" data-status="waiting">Waiting on member <span id="tkCountWaiting"></span></button>
      <button class="chip" type="button" data-status="closed">Closed <span id="tkCountClosed"></span></button>
      <button class="chip" type="button" data-status="">All</button>
    </div>
    <label class="tk-mine"><input type="checkbox" id="tkMine"> Assigned to me</label>
    <div class="search tk-search"><input class="in" id="tkSearch" placeholder="Search name, email, subject or #number" autocomplete="off"></div>
  </div>
  <div class="tk-grid">
    <div class="card tk-list-card">
      <ul class="tk-list" id="tkList" aria-label="Tickets"></ul>
      <p class="empty-note" id="tkEmpty" hidden>No tickets here.</p>
    </div>
    <div class="card tk-detail" id="tkDetail">
      <p class="empty-note" id="tkPick">Pick a ticket to read and reply.</p>
      <div id="tkOpen" hidden>
        <div class="tk-head">
          <div>
            <div class="tk-no" id="tkNo"></div>
            <h2 class="tk-subject" id="tkSubject"></h2>
            <div class="tk-member"><a class="link" id="tkMember" href="#"></a> <span id="tkEmail"></span> <span class="badge blue" id="tkCat"></span></div>
          </div>
          <div class="tk-controls">
            <label class="f">Status<select class="in" id="tkStatus">
              <?php foreach ( nab_ticket_statuses() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l[0] ); ?></option><?php endforeach; ?>
            </select></label>
            <label class="f">Assigned to<select class="in" id="tkAssignee"><option value="0">Nobody</option>
              <?php foreach ( nab_staff_tickets_team() as $p ) : ?><option value="<?php echo (int) $p['id']; ?>"><?php echo esc_html( $p['name'] ); ?></option><?php endforeach; ?>
            </select></label>
          </div>
        </div>
        <div class="tk-thread" id="tkThread"></div>
        <form class="tk-reply" id="tkReply" autocomplete="off">
          <label class="f">Your reply<textarea class="in" name="text" id="tkText" placeholder="Write your reply to the member"></textarea></label>
          <div class="row">
            <button class="btn primary" type="submit" data-mode="reply">Send reply</button>
            <button class="btn" type="submit" data-mode="close">Send and close</button>
            <button class="btn" type="submit" data-mode="note" title="Only the team sees notes">Add internal note</button>
            <a class="link" id="tkAssist" href="#">Draft with the Reply Assistant</a>
            <span class="form-msg" id="tkMsg" role="status"></span>
          </div>
        </form>
      </div>
    </div>
  </div>
  <script>window.NABSTAFF_TICKETS=<?php echo wp_json_encode( [ 'me' => get_current_user_id(), 'open' => absint( $_GET['t'] ?? 0 ), 'lookup' => nab_staff_url( 'lookup' ), 'reply' => nab_staff_url( 'reply' ) ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;</script>
  <?php endif; ?>
</section>
