<?php
/**
 * Tickets (v2.0.0). Replaces Freshdesk. v2.1.0: files, and the member is told
 * when a ticket is resolved or closed.
 *
 * Members raise tickets from the member portal (Support Center and Collection
 * Assistance); staff can also log one for a phone call or an email. Staff
 * answer in /staff/tickets/, members read the answer by email and in their
 * Support Center, and reply there.
 *
 * Storage: private post type nab_staff_ticket. Title = subject.
 *   _num       ticket number shown to everyone (1001, 1002, ...)
 *   _member    member user ID (0 if the email has no account)
 *   _email, _name, _category, _source (portal | collection | staff)
 *   _status    open | pending (waiting on member) | resolved | closed
 *   _priority  low | normal | high | urgent
 *   _assignee  staff user ID, 0 = unassigned
 *   _updated   time of the last change (for sorting)
 *   _last_from member | staff (who wrote last, for "no reply yet")
 *   _thread    list of entries: t = member | staff | note | event, uid, text, time, files (ids)
 *   _files     attached files (see inc/ticket-files.php)
 *
 * Members never see internal notes or events. Replies to the emails are not
 * read (they come from noreply@), so every email points to the portal.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', function () {
    register_post_type( 'nab_staff_ticket', [ 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false, 'query_var' => false, 'supports' => [ 'title', 'editor' ], 'label' => 'Tickets' ] );
} );

/** status => [ staff label, badge tone, member label, old Freshdesk number ] */
function nab_staff_ticket_statuses() {
    return [
        'open'     => [ 'Open', 'warn', 'Received', 2 ],
        'pending'  => [ 'Waiting on member', 'blue', 'Waiting on you', 3 ],
        'resolved' => [ 'Resolved', 'good', 'Resolved', 4 ],
        'closed'   => [ 'Closed', '', 'Closed', 5 ],
    ];
}
function nab_staff_ticket_priorities() {
    return [ 'low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent' ];
}
/** Same topics as the member portal Support Center form, plus Collection Assistance. */
function nab_staff_ticket_categories() {
    return [ 'Cancellation', 'Refund', 'Billing Issue', 'Technical Concern', 'Dispute Query', 'Credit Report Question', 'Membership Access', 'Collection Assistance', 'General Inquiry' ];
}

/** Hours without a reply before an open ticket shows as late. */
function nab_staff_ticket_late_hours() {
    return (int) apply_filters( 'nab_staff_ticket_late_hours', 24 );
}

/* ── Reading ─────────────────────────────────────────────── */

function nab_staff_ticket_by_num( $num ) {
    $num = (int) $num;
    if ( $num < 1 ) return null;
    $p = get_posts( [ 'post_type' => 'nab_staff_ticket', 'post_status' => 'publish', 'numberposts' => 1, 'meta_query' => [ [ 'key' => '_num', 'value' => (string) $num ] ] ] );
    return $p ? $p[0] : null;
}

function nab_staff_ticket_thread( $id ) {
    $t = get_post_meta( $id, '_thread', true );
    return is_array( $t ) ? $t : [];
}

/** Short view of a ticket for lists (and the top of the ticket page). */
function nab_staff_ticket_view( $p ) {
    $id       = $p->ID;
    $st       = nab_staff_ticket_statuses();
    $status   = get_post_meta( $id, '_status', true ) ?: 'open';
    $prio     = get_post_meta( $id, '_priority', true ) ?: 'normal';
    $assignee = (int) get_post_meta( $id, '_assignee', true );
    $updated  = (int) get_post_meta( $id, '_updated', true );
    $last     = get_post_meta( $id, '_last_from', true );
    $late     = $status === 'open' && $last === 'member' && $updated && time() - $updated > nab_staff_ticket_late_hours() * HOUR_IN_SECONDS;
    return [
        'id'            => $id,
        'num'           => (int) get_post_meta( $id, '_num', true ),
        'subject'       => nab_staff_title( $p ),
        'name'          => get_post_meta( $id, '_name', true ) ?: get_post_meta( $id, '_email', true ),
        'email'         => get_post_meta( $id, '_email', true ),
        'member'        => (int) get_post_meta( $id, '_member', true ),
        'category'      => get_post_meta( $id, '_category', true ) ?: 'General Inquiry',
        'source'        => get_post_meta( $id, '_source', true ) ?: 'portal',
        'status'        => $status,
        'statusLabel'   => $late ? 'No reply for ' . floor( ( time() - $updated ) / HOUR_IN_SECONDS ) . 'h' : ( $st[ $status ][0] ?? 'Open' ),
        'tone'          => $late ? 'bad' : ( $st[ $status ][1] ?? 'warn' ),
        'late'          => $late,
        'priority'      => $prio,
        'priorityLabel' => nab_staff_ticket_priorities()[ $prio ] ?? 'Normal',
        'assignee'      => $assignee,
        'assigneeName'  => $assignee ? ( $assignee === get_current_user_id() ? 'You' : nab_staff_person( $assignee )['name'] ) : '',
        'updated'       => $updated ? nab_staff_when( gmdate( 'Y-m-d H:i:s', $updated ) ) : '',
        'created'       => wp_date( 'M j, Y', strtotime( $p->post_date_gmt . ' UTC' ) ),
        'lastFrom'      => $last,
    ];
}

/** The ticket page: the view plus the conversation. */
function nab_staff_ticket_full( $p ) {
    $v      = nab_staff_ticket_view( $p );
    $member = $v['name'];
    $id     = $p->ID;
    $v['thread'] = array_map( function ( $e ) use ( $member, $id ) {
        $who = $e['t'] === 'member' ? [ 'name' => $member, 'init' => nab_staff_initials( $member ) ] : nab_staff_person( (int) ( $e['uid'] ?? 0 ) );
        return [ 't' => $e['t'], 'name' => $who['name'], 'init' => $who['init'], 'text' => (string) $e['text'], 'when' => wp_date( 'M j, g:i A', (int) $e['time'] ), 'files' => nab_staff_ticket_entry_files( $id, $e, 'staff' ) ];
    }, nab_staff_ticket_thread( $id ) );
    return $v;
}

function nab_staff_initials( $name ) {
    $parts = preg_split( '/\s+/', trim( (string) $name ) );
    return strtoupper( substr( $parts[0] ?? '', 0, 1 ) . substr( $parts[1] ?? '', 0, 1 ) ) ?: '?';
}

/** List filters: view => meta_query. */
function nab_staff_ticket_views() {
    $me      = (string) get_current_user_id();
    $working = [ 'key' => '_status', 'value' => [ 'open', 'pending' ], 'compare' => 'IN' ];
    return [
        'mine'       => [ 'Mine', [ $working, [ 'key' => '_assignee', 'value' => $me ] ] ],
        'unassigned' => [ 'Unassigned', [ [ 'key' => '_status', 'value' => 'open' ], [ 'key' => '_assignee', 'value' => '0' ] ] ],
        'open'       => [ 'All open', [ $working ] ],
        'waiting'    => [ 'Waiting on member', [ [ 'key' => '_status', 'value' => 'pending' ] ] ],
        'done'       => [ 'Resolved', [ [ 'key' => '_status', 'value' => [ 'resolved', 'closed' ], 'compare' => 'IN' ] ] ],
        'all'        => [ 'All', [] ],
    ];
}

function nab_staff_ticket_query_args( $meta, $q = '' ) {
    $args = [ 'post_type' => 'nab_staff_ticket', 'post_status' => 'publish', 'meta_key' => '_updated', 'orderby' => 'meta_value_num', 'order' => 'DESC' ];
    $q    = trim( (string) $q );
    if ( $q !== '' ) {
        if ( preg_match( '/^#?(\d{1,9})$/', $q, $m ) ) $meta[] = [ 'key' => '_num', 'value' => $m[1] ];
        elseif ( strpos( $q, '@' ) !== false ) $meta[] = [ 'key' => '_email', 'value' => $q, 'compare' => 'LIKE' ];
        else {
            // Words: subject and messages, or the member's name or email.
            $base = [ 'post_type' => 'nab_staff_ticket', 'post_status' => 'publish', 'numberposts' => 500, 'fields' => 'ids' ];
            $ids  = array_merge(
                get_posts( $base + [ 's' => $q ] ),
                get_posts( $base + [ 'meta_query' => [ [ 'relation' => 'OR', [ 'key' => '_name', 'value' => $q, 'compare' => 'LIKE' ], [ 'key' => '_email', 'value' => $q, 'compare' => 'LIKE' ] ] ] ] )
            );
            $args['post__in'] = $ids ? array_values( array_unique( array_map( 'intval', $ids ) ) ) : [ 0 ];
        }
    }
    if ( $meta ) $args['meta_query'] = array_merge( [ 'relation' => 'AND' ], $meta );
    return $args;
}

/** Tickets for a list view, newest activity first. */
function nab_staff_tickets( $view = 'open', $q = '', $page = 1, $per = 50 ) {
    $views = nab_staff_ticket_views();
    $meta  = $views[ $view ][1] ?? $views['open'][1];
    $args  = nab_staff_ticket_query_args( $meta, $q ) + [ 'numberposts' => $per + 1, 'offset' => max( 0, $page - 1 ) * $per ];
    $posts = get_posts( $args );
    return [ 'rows' => array_map( 'nab_staff_ticket_view', array_slice( $posts, 0, $per ) ), 'more' => count( $posts ) > $per ];
}

function nab_staff_ticket_count( $view ) {
    $views = nab_staff_ticket_views();
    $args  = nab_staff_ticket_query_args( $views[ $view ][1] ?? [] ) + [ 'numberposts' => -1, 'fields' => 'ids' ];
    unset( $args['meta_key'], $args['orderby'] );
    return count( get_posts( $args ) );
}

/** Sidebar badge: open tickets that are mine or nobody's. */
add_filter( 'nab_staff_screens', function ( $screens ) {
    if ( isset( $screens['tickets'] ) && is_user_logged_in() && nab_staff_can( 'use' ) ) {
        $n = nab_staff_ticket_count( 'unassigned' ) + nab_staff_ticket_count( 'mine' );
        if ( $n ) $screens['tickets']['badge'] = $n > 99 ? '99+' : (string) $n;
    }
    return $screens;
} );

/** A member's tickets for Member Lookup (newest first). */
function nab_staff_member_ticket_list( $uid, $email ) {
    $or = [ 'relation' => 'OR', [ 'key' => '_member', 'value' => (string) (int) $uid ] ];
    if ( is_email( $email ) ) $or[] = [ 'key' => '_email', 'value' => strtolower( $email ) ];
    $posts = get_posts( [ 'post_type' => 'nab_staff_ticket', 'post_status' => 'publish', 'numberposts' => 20, 'meta_key' => '_updated', 'orderby' => 'meta_value_num', 'order' => 'DESC', 'meta_query' => [ $or ] ] );
    return array_map( 'nab_staff_ticket_view', $posts );
}

/* ── Writing ─────────────────────────────────────────────── */

/**
 * Open a ticket. Used by the member portal (source portal or collection) and
 * by staff (source staff). $a: email, name, subject, message, category,
 * priority, member (user ID), source, assignee, by (staff user ID),
 * files (already taken by nab_staff_ticket_take_files(); removed again on error).
 * Returns [ 'id', 'num' ] or [ 'error' ].
 */
function nab_staff_ticket_create( $a ) {
    $files = (array) ( $a['files'] ?? [] );
    $r     = nab_staff_ticket_create_inner( $a, $files );
    if ( isset( $r['error'] ) ) nab_staff_ticket_drop_files( $files );
    return $r;
}

function nab_staff_ticket_create_inner( $a, $files ) {
    $email   = strtolower( sanitize_email( $a['email'] ?? '' ) );
    $subject = mb_substr( sanitize_text_field( $a['subject'] ?? '' ), 0, 180 );
    $message = mb_substr( sanitize_textarea_field( $a['message'] ?? '' ), 0, 20000 );
    if ( ! is_email( $email ) ) return [ 'error' => 'Please add a valid email address.' ];
    if ( $subject === '' ) return [ 'error' => 'Please add a subject.' ];
    if ( trim( $message ) === '' ) return [ 'error' => 'Please write the message.' ];

    $member = (int) ( $a['member'] ?? 0 );
    if ( ! $member && ( $u = get_user_by( 'email', $email ) ) && nab_staff_is_member( $u ) ) $member = $u->ID;
    $cat    = in_array( $a['category'] ?? '', nab_staff_ticket_categories(), true ) ? $a['category'] : 'General Inquiry';
    $prio   = isset( nab_staff_ticket_priorities()[ $a['priority'] ?? '' ] ) ? $a['priority'] : 'normal';
    $source = in_array( $a['source'] ?? '', [ 'portal', 'collection', 'staff' ], true ) ? $a['source'] : 'portal';
    $by     = (int) ( $a['by'] ?? 0 );
    $assign = (int) ( $a['assignee'] ?? 0 );
    if ( $assign && ! nab_staff_can( 'use', $assign ) ) $assign = 0;

    $num = (int) get_option( 'nab_staff_ticket_seq', 1000 ) + 1;
    update_option( 'nab_staff_ticket_seq', $num, false );

    $id = wp_insert_post( [ 'post_type' => 'nab_staff_ticket', 'post_status' => 'publish', 'post_title' => $subject, 'post_content' => $message, 'post_author' => $by ], true );
    if ( is_wp_error( $id ) || ! $id ) return [ 'error' => 'The ticket could not be saved. Please try again.' ];

    $now    = time();
    $thread = [ [ 't' => 'member', 'uid' => $member, 'text' => $message, 'time' => $now, 'files' => nab_staff_ticket_keep_files( $id, $files ) ] ];
    if ( $source === 'staff' && $by ) $thread[] = [ 't' => 'event', 'uid' => $by, 'text' => 'logged this ticket for the member', 'time' => $now ];
    foreach ( [
        '_num' => $num, '_member' => $member, '_email' => $email, '_name' => mb_substr( sanitize_text_field( $a['name'] ?? '' ), 0, 120 ),
        '_category' => $cat, '_source' => $source, '_status' => 'open', '_priority' => $prio, '_assignee' => $assign,
        '_updated' => $now, '_last_from' => 'member', '_thread' => $thread,
    ] as $k => $v ) update_post_meta( $id, $k, $v );

    nab_staff_ticket_email_member_received( $id );
    if ( $assign && $assign !== $by ) nab_staff_ticket_email_staff( $assign, $id, 'assigned' );
    elseif ( ! $assign && $source !== 'staff' ) nab_staff_ticket_email_new( $id );
    return [ 'id' => $id, 'num' => $num ];
}

function nab_staff_ticket_add( $id, $entry, $meta = [] ) {
    $thread   = nab_staff_ticket_thread( $id );
    $thread[] = $entry + [ 'time' => time() ];
    update_post_meta( $id, '_thread', array_slice( $thread, -500 ) );
    update_post_meta( $id, '_updated', time() );
    foreach ( $meta as $k => $v ) update_post_meta( $id, $k, $v );
}

/** Staff loading a ticket from an AJAX request. */
function nab_staff_ticket_req() {
    $p = get_post( absint( $_POST['id'] ?? 0 ) );
    return $p && $p->post_type === 'nab_staff_ticket' && $p->post_status === 'publish' ? $p : null;
}

function nab_staff_ticket_ajax_reply() {
    $p = nab_staff_ticket_req();
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    $text  = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 20000 );
    $after = sanitize_key( $_POST['after'] ?? 'pending' );
    if ( trim( $text ) === '' && empty( $_FILES['files'] ) ) return [ 'error' => 'Write the reply first.' ];
    if ( ! in_array( $after, [ 'open', 'pending', 'resolved' ], true ) ) $after = 'pending';
    $up = nab_staff_ticket_take_files();
    if ( isset( $up['error'] ) ) return $up;
    if ( trim( $text ) === '' && ! $up['files'] ) return [ 'error' => 'Write the reply first.' ];
    $me   = get_current_user_id();
    $was  = get_post_meta( $p->ID, '_status', true );
    $meta = [ '_status' => $after, '_last_from' => 'staff' ];
    if ( ! (int) get_post_meta( $p->ID, '_assignee', true ) ) $meta['_assignee'] = $me;
    nab_staff_ticket_add( $p->ID, [ 't' => 'staff', 'uid' => $me, 'text' => $text, 'files' => nab_staff_ticket_keep_files( $p->ID, $up['files'] ) ], $meta );
    $resolved = $after === 'resolved' && $was !== 'resolved';
    $sent = nab_staff_ticket_email_member_reply( $p->ID, $text, $up['files'], $resolved );
    $mid  = (int) get_post_meta( $p->ID, '_member', true );
    if ( $mid && function_exists( 'nab_add_auto_notification' ) ) {
        $n = (int) get_post_meta( $p->ID, '_num', true );
        if ( $resolved ) {
            nab_add_auto_notification( $mid, 'support', 'Ticket #' . $n . ' resolved', 'We replied to your ticket #' . $n . ' and marked it resolved. Still need help? Reply in Support Center.', MINUTE_IN_SECONDS );
        } else {
            nab_add_auto_notification( $mid, 'support', 'New reply on ticket #' . $n, 'We replied to your ticket #' . $n . '. Open Support Center to read it.', MINUTE_IN_SECONDS );
        }
    }
    return [ 'ticket' => nab_staff_ticket_full( get_post( $p->ID ) ), 'message' => $sent ? 'Reply sent.' : 'Reply saved, but the email to the member didn\'t send. They can still see it in their portal.' ];
}

function nab_staff_ticket_ajax_note() {
    $p = nab_staff_ticket_req();
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    $text = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 5000 );
    if ( trim( $text ) === '' && empty( $_FILES['files'] ) ) return [ 'error' => 'Write the note first.' ];
    $up = nab_staff_ticket_take_files();
    if ( isset( $up['error'] ) ) return $up;
    if ( trim( $text ) === '' && ! $up['files'] ) return [ 'error' => 'Write the note first.' ];
    nab_staff_ticket_add( $p->ID, [ 't' => 'note', 'uid' => get_current_user_id(), 'text' => $text, 'files' => nab_staff_ticket_keep_files( $p->ID, $up['files'] ) ] );
    return [ 'ticket' => nab_staff_ticket_full( get_post( $p->ID ) ), 'message' => 'Note added. Only the team can see it.' ];
}

/** Change status, priority, topic or who it's assigned to. */
function nab_staff_ticket_ajax_update() {
    $p = nab_staff_ticket_req();
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    $field = sanitize_key( $_POST['field'] ?? '' );
    $value = sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );
    $me    = get_current_user_id();
    $id    = $p->ID;
    switch ( $field ) {
        case 'status':
            $st = nab_staff_ticket_statuses();
            if ( ! isset( $st[ $value ] ) ) return [ 'error' => 'Unknown status.' ];
            $was = get_post_meta( $id, '_status', true );
            nab_staff_ticket_add( $id, [ 't' => 'event', 'uid' => $me, 'text' => 'set the status to ' . $st[ $value ][0] ], [ '_status' => $value ] );
            // Resolved or Closed: tell the member (email and portal notification).
            if ( $value !== $was && in_array( $value, [ 'resolved', 'closed' ], true ) ) {
                $sent = nab_staff_ticket_notify_member_done( $id, $value );
                return [ 'ticket' => nab_staff_ticket_full( get_post( $id ) ), 'message' => $sent ? 'Done. The member was emailed that the ticket is ' . strtolower( $st[ $value ][0] ) . '.' : 'Saved, but the email to the member didn\'t send.' ];
            }
            break;
        case 'priority':
            $pr = nab_staff_ticket_priorities();
            if ( ! isset( $pr[ $value ] ) ) return [ 'error' => 'Unknown priority.' ];
            nab_staff_ticket_add( $id, [ 't' => 'event', 'uid' => $me, 'text' => 'set the priority to ' . $pr[ $value ] ], [ '_priority' => $value ] );
            break;
        case 'category':
            if ( ! in_array( $value, nab_staff_ticket_categories(), true ) ) return [ 'error' => 'Unknown topic.' ];
            nab_staff_ticket_add( $id, [ 't' => 'event', 'uid' => $me, 'text' => 'changed the topic to ' . $value ], [ '_category' => $value ] );
            break;
        case 'assignee':
            $to = (int) $value;
            if ( $to && ! nab_staff_can( 'use', $to ) ) return [ 'error' => 'That person can\'t use the staff portal.' ];
            $text = ! $to ? 'unassigned the ticket' : ( $to === $me ? 'took the ticket' : 'assigned the ticket to ' . nab_staff_person( $to )['name'] );
            nab_staff_ticket_add( $id, [ 't' => 'event', 'uid' => $me, 'text' => $text ], [ '_assignee' => $to ] );
            if ( $to && $to !== $me ) nab_staff_ticket_email_staff( $to, $id, 'assigned' );
            break;
        default:
            return [ 'error' => 'Unknown change.' ];
    }
    return [ 'ticket' => nab_staff_ticket_full( get_post( $id ) ) ];
}

/** Staff log a ticket for a phone call or an email. */
function nab_staff_ticket_ajax_create() {
    $in = wp_unslash( $_POST );
    $up = nab_staff_ticket_take_files();
    if ( isset( $up['error'] ) ) return $up;
    $r  = nab_staff_ticket_create( [
        'files'    => $up['files'],
        'email'    => $in['email'] ?? '',
        'name'     => $in['name'] ?? '',
        'subject'  => $in['subject'] ?? '',
        'message'  => $in['message'] ?? '',
        'category' => $in['category'] ?? '',
        'priority' => $in['priority'] ?? 'normal',
        'source'   => 'staff',
        'by'       => get_current_user_id(),
        'assignee' => ! empty( $in['mine'] ) ? get_current_user_id() : 0,
    ] );
    if ( isset( $r['error'] ) ) return $r;
    if ( empty( get_post_meta( $r['id'], '_name', true ) ) && ( $m = (int) get_post_meta( $r['id'], '_member', true ) ) ) {
        update_post_meta( $r['id'], '_name', nab_staff_member_name( get_userdata( $m ) ) );
    }
    return [ 'num' => $r['num'], 'url' => add_query_arg( 't', $r['num'], nab_staff_url( 'ticket' ) ) ];
}

function nab_staff_ticket_ajax_delete() {
    $p = nab_staff_ticket_req();
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    nab_staff_ticket_drop_files( get_post_meta( $p->ID, '_files', true ) );
    wp_delete_post( $p->ID, true );
    return [ 'deleted' => true ];
}

/** AI reply for a ticket: reads the whole conversation (internal notes as background). */
function nab_staff_ticket_ajax_suggest() {
    $p = nab_staff_ticket_req();
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    $v     = nab_staff_ticket_full( $p );
    $lines = [ 'Subject: ' . $v['subject'] ];
    foreach ( $v['thread'] as $e ) {
        if ( $e['t'] === 'event' ) continue;
        $label   = $e['t'] === 'member' ? 'Member' : ( $e['t'] === 'note' ? 'Internal note from our team (background only, do not quote it)' : 'Our reply' );
        $att     = $e['files'] ? "\n[Attached: " . nab_staff_ticket_file_names( $e['files'] ) . ']' : '';
        $lines[] = $label . ' (' . $e['when'] . "):\n" . $e['text'] . $att;
    }
    $_POST['message'] = mb_substr( implode( "\n\n", $lines ), -8000 );
    $_POST['member']  = $v['email'];
    return nab_staff_ai_reply();
}

/* ── Member side (called by the member portal) ───────────── */

/** Is this ticket the member's? */
function nab_staff_ticket_owned( $p, $uid ) {
    if ( ! $p || $p->post_type !== 'nab_staff_ticket' || $p->post_status !== 'publish' ) return false;
    $u = get_userdata( $uid );
    if ( ! $u ) return false;
    $m = (int) get_post_meta( $p->ID, '_member', true );
    return $m === (int) $uid || ( ! $m && strcasecmp( get_post_meta( $p->ID, '_email', true ), $u->user_email ) === 0 );
}

/** What a member sees in their list. */
function nab_staff_ticket_member_view( $p ) {
    $st     = nab_staff_ticket_statuses();
    $status = get_post_meta( $p->ID, '_status', true ) ?: 'open';
    return [
        'num'      => (int) get_post_meta( $p->ID, '_num', true ),
        'subject'  => nab_staff_title( $p ),
        'status'   => $status,
        'label'    => $st[ $status ][2] ?? 'Received',
        'created'  => wp_date( 'M j, Y', strtotime( $p->post_date_gmt . ' UTC' ) ),
        'updated'  => wp_date( 'M j, Y', (int) get_post_meta( $p->ID, '_updated', true ) ),
        'replied'  => get_post_meta( $p->ID, '_last_from', true ) === 'staff',
        'canReply' => $status !== 'closed',
    ];
}

function nab_staff_ticket_member_list( $uid ) {
    $u = get_userdata( $uid );
    if ( ! $u ) return [];
    $posts = get_posts( [ 'post_type' => 'nab_staff_ticket', 'post_status' => 'publish', 'numberposts' => 50, 'meta_key' => '_updated', 'orderby' => 'meta_value_num', 'order' => 'DESC',
        'meta_query' => [ [ 'relation' => 'OR', [ 'key' => '_member', 'value' => (string) (int) $uid ], [ 'key' => '_email', 'value' => strtolower( $u->user_email ) ] ] ] ] );
    $posts = array_filter( $posts, function ( $p ) use ( $uid ) { return nab_staff_ticket_owned( $p, $uid ); } );
    return array_values( array_map( 'nab_staff_ticket_member_view', $posts ) );
}

/** One ticket for the member: their messages and our replies (no notes or events). */
function nab_staff_ticket_member_get( $uid, $num ) {
    $p = nab_staff_ticket_by_num( $num );
    if ( ! nab_staff_ticket_owned( $p, $uid ) ) return null;
    $v = nab_staff_ticket_member_view( $p );
    $v['thread'] = [];
    foreach ( nab_staff_ticket_thread( $p->ID ) as $e ) {
        if ( ! in_array( $e['t'], [ 'member', 'staff' ], true ) ) continue;
        $first         = $e['t'] === 'staff' ? ( get_userdata( (int) $e['uid'] )->first_name ?? '' ) : '';
        $v['thread'][] = [ 'from' => $e['t'] === 'member' ? 'You' : trim( $first . ( $first ? ', ' : '' ) . 'NAB Solutions' ), 'mine' => $e['t'] === 'member', 'text' => (string) $e['text'], 'when' => wp_date( 'M j, Y g:i A', (int) $e['time'] ), 'files' => nab_staff_ticket_entry_files( $p->ID, $e, 'member', $v['num'] ) ];
    }
    return $v;
}

/** $with_files: take the files sent with the request ($_FILES['files']). */
function nab_staff_ticket_member_reply( $uid, $num, $text, $with_files = false ) {
    $p = nab_staff_ticket_by_num( $num );
    if ( ! nab_staff_ticket_owned( $p, $uid ) ) return [ 'error' => 'Ticket not found.' ];
    if ( get_post_meta( $p->ID, '_status', true ) === 'closed' ) return [ 'error' => 'This ticket is closed. Please open a new ticket and we\'ll help you there.' ];
    $text = mb_substr( sanitize_textarea_field( $text ), 0, 20000 );
    $sent_files = $with_files && ! empty( $_FILES['files'] );
    if ( trim( $text ) === '' && ! $sent_files ) return [ 'error' => 'Please write your message.' ];
    $key = 'nab_ticket_reply_' . $uid;
    if ( (int) get_transient( $key ) >= 20 ) return [ 'error' => 'You\'ve sent a lot of messages in the last hour. Our team will be in touch soon.' ];
    $up = $sent_files ? nab_staff_ticket_take_files() : [ 'files' => [] ];
    if ( isset( $up['error'] ) ) return $up;
    if ( trim( $text ) === '' && ! $up['files'] ) return [ 'error' => 'Please write your message.' ];
    set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
    nab_staff_ticket_add( $p->ID, [ 't' => 'member', 'uid' => $uid, 'text' => $text, 'files' => nab_staff_ticket_keep_files( $p->ID, $up['files'] ) ], [ '_status' => 'open', '_last_from' => 'member' ] );
    $assignee = (int) get_post_meta( $p->ID, '_assignee', true );
    if ( $assignee ) nab_staff_ticket_email_staff( $assignee, $p->ID, 'reply' );
    return [ 'ticket' => nab_staff_ticket_member_get( $uid, $num ) ];
}

/* ── Emails ──────────────────────────────────────────────── */

function nab_staff_support_url() {
    $pages = get_pages( [ 'meta_key' => '_wp_page_template', 'meta_value' => 'nab-support', 'number' => 1 ] );
    return ! empty( $pages ) ? get_permalink( $pages[0]->ID ) : home_url( '/' );
}

/** Simple branded email. $paras are HTML paragraphs (already escaped). */
function nab_staff_email( $to, $subject, $heading, $paras, $button = null ) {
    $host = wp_parse_url( home_url(), PHP_URL_HOST );
    $p    = 'style="color:#424242;line-height:1.7;margin:0 0 16px;"';
    $html = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,sans-serif;">'
        . '<table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:36px 16px;">'
        . '<table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;max-width:600px;">'
        . '<tr><td style="background:#0D5C9B;padding:22px 36px;"><h1 style="color:#fff;margin:0;font-size:18px;">' . esc_html( $heading ) . '</h1></td></tr>'
        . '<tr><td style="padding:30px 36px;">';
    foreach ( $paras as $x ) $html .= '<p ' . $p . '>' . $x . '</p>';
    if ( $button ) $html .= '<a href="' . esc_url( $button[1] ) . '" style="display:inline-block;background:#0D5C9B;color:#fff;padding:13px 26px;border-radius:8px;text-decoration:none;font-weight:700;margin:4px 0 8px;">' . esc_html( $button[0] ) . '</a>';
    $html .= '</td></tr></table></td></tr></table></body></html>';
    return (bool) wp_mail( $to, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8', 'From: NAB Solutions <noreply@' . $host . '>' ] );
}

function nab_staff_ticket_first_name( $id ) {
    $m = (int) get_post_meta( $id, '_member', true );
    $u = $m ? get_userdata( $m ) : null;
    $f = $u ? ( get_user_meta( $m, 'nab_first_name', true ) ?: $u->first_name ) : '';
    if ( ! $f ) $f = strtok( (string) get_post_meta( $id, '_name', true ), ' ' );
    return $f ?: 'there';
}

/** "We got your request" to the member. */
function nab_staff_ticket_email_member_received( $id ) {
    $num = (int) get_post_meta( $id, '_num', true );
    return nab_staff_email( get_post_meta( $id, '_email', true ), 'We got your request #' . $num, 'NAB Solutions Support', [
        'Hi ' . esc_html( nab_staff_ticket_first_name( $id ) ) . ',',
        'Thanks for getting in touch. We got your request <b>#' . $num . ': ' . esc_html( nab_staff_title( $id ) ) . '</b>. Our team will get back to you within 1 to 2 business days.',
        'We\'ll email you when we reply. You can also see your request any time in the Support Center of your member portal.',
    ], [ 'Open Support Center', add_query_arg( 'ticket', $num, nab_staff_support_url() ) ] );
}

/** Our reply to the member, with the text, and a link to answer in the portal. */
function nab_staff_ticket_email_member_reply( $id, $text, $files = [], $resolved = false ) {
    $num = (int) get_post_meta( $id, '_num', true );
    return nab_staff_email( get_post_meta( $id, '_email', true ), 'Re: ' . nab_staff_title( $id ) . ' [#' . $num . ']', 'NAB Solutions Support', array_filter( [
        nl2br( esc_html( $text ) ),
        $files ? 'We attached ' . ( count( $files ) === 1 ? 'a file' : count( $files ) . ' files' ) . ' (' . esc_html( nab_staff_ticket_file_names( $files ) ) . '). You can open ' . ( count( $files ) === 1 ? 'it' : 'them' ) . ' in the Support Center.' : '',
        $resolved ? '<b>We\'ve marked this ticket as resolved.</b> If you still need help, just reply in the Support Center and we\'ll pick it up again.' : '',
        '<span style="color:#64748b;font-size:13px;">To answer, please use the button below. Replies to this email don\'t reach our team.</span>',
    ] ), [ 'Reply in Support Center', add_query_arg( 'ticket', $num, nab_staff_support_url() ) ] );
}

/**
 * Staff set the ticket to Resolved or Closed: email the member and add a
 * portal notification. (A reply sent as Resolved says so in the reply email.)
 */
function nab_staff_ticket_notify_member_done( $id, $status ) {
    $num   = (int) get_post_meta( $id, '_num', true );
    $hi    = 'Hi ' . esc_html( nab_staff_ticket_first_name( $id ) ) . ',';
    $title = '<b>#' . $num . ': ' . esc_html( nab_staff_title( $id ) ) . '</b>';
    if ( $status === 'closed' ) {
        $subject = 'Your ticket #' . $num . ' is closed';
        $lines   = [ $hi, 'Your ticket ' . $title . ' is now closed.', 'If you need more help, please send us a new request from the Support Center.' ];
        $bell    = [ 'Ticket #' . $num . ' closed', 'Your ticket #' . $num . ' is now closed. Need more help? Send a new request in Support Center.' ];
    } else {
        $subject = 'Your ticket #' . $num . ' is resolved';
        $lines   = [ $hi, 'We\'ve marked your ticket ' . $title . ' as resolved.', 'If you still need help, just reply in the Support Center and we\'ll pick it up again.' ];
        $bell    = [ 'Ticket #' . $num . ' resolved', 'We marked your ticket #' . $num . ' as resolved. Still need help? Reply in Support Center.' ];
    }
    $mid = (int) get_post_meta( $id, '_member', true );
    if ( $mid && function_exists( 'nab_add_auto_notification' ) ) nab_add_auto_notification( $mid, 'support', $bell[0], $bell[1], MINUTE_IN_SECONDS );
    return nab_staff_email( get_post_meta( $id, '_email', true ), $subject, 'NAB Solutions Support', $lines, [ 'Open Support Center', add_query_arg( 'ticket', $num, nab_staff_support_url() ) ] );
}

/** To a team member: a ticket was assigned to them, or the member replied. */
function nab_staff_ticket_email_staff( $uid, $id, $why ) {
    $u = get_userdata( $uid );
    if ( ! $u ) return false;
    $num  = (int) get_post_meta( $id, '_num', true );
    $name = get_post_meta( $id, '_name', true ) ?: get_post_meta( $id, '_email', true );
    $by   = wp_get_current_user();
    $line = $why === 'reply'
        ? esc_html( $name ) . ' replied on ticket <b>#' . $num . ': ' . esc_html( nab_staff_title( $id ) ) . '</b>.'
        : esc_html( trim( $by->first_name ) ?: 'Someone' ) . ' assigned ticket <b>#' . $num . ': ' . esc_html( nab_staff_title( $id ) ) . '</b> to you.';
    if ( $why !== 'reply' && ! $by->exists() ) $line = 'Ticket <b>#' . $num . ': ' . esc_html( nab_staff_title( $id ) ) . '</b> was assigned to you.';
    return nab_staff_email( $u->user_email, ( $why === 'reply' ? 'New reply on #' : 'Ticket assigned to you: #' ) . $num, 'NAB Staff Portal', [ 'Hi ' . esc_html( $u->first_name ?: 'there' ) . ',', $line ], [ 'Open the ticket', add_query_arg( 't', $num, nab_staff_url( 'ticket' ) ) ] );
}

/** New unassigned ticket from a member: tell the Care Managers (or the site admin email if there are none). */
function nab_staff_ticket_email_new( $id ) {
    $ids = get_users( [ 'role__in' => [ 'nab_staff_manager' ], 'fields' => 'ID', 'number' => 20 ] );
    $to  = array_filter( array_map( function ( $i ) { $u = get_userdata( $i ); return $u && ! get_user_meta( $i, 'nab_staff_removed', true ) ? $u->user_email : ''; }, $ids ) );
    if ( ! $to ) $to = [ get_option( 'admin_email' ) ];
    $num  = (int) get_post_meta( $id, '_num', true );
    $name = get_post_meta( $id, '_name', true ) ?: get_post_meta( $id, '_email', true );
    $cat  = get_post_meta( $id, '_category', true );
    $files = get_post_meta( $id, '_files', true ) ?: [];
    foreach ( array_unique( array_filter( $to ) ) as $email ) {
        nab_staff_email( $email, 'New ticket #' . $num . ': ' . nab_staff_title( $id ), 'NAB Staff Portal', array_filter( [
            'New ticket from ' . esc_html( $name ) . ' (' . esc_html( $cat ) . '):',
            '<b>' . esc_html( nab_staff_title( $id ) ) . '</b><br>' . nl2br( esc_html( mb_substr( nab_staff_content( $id ), 0, 600 ) ) ),
            $files ? 'Files attached: ' . esc_html( nab_staff_ticket_file_names( $files ) ) : '',
            'Nobody has taken it yet.',
        ] ), [ 'Open the ticket', add_query_arg( 't', $num, nab_staff_url( 'ticket' ) ) ] );
    }
}
