<?php
/**
 * NAB Member Portal — Support tickets (v1.27.0)
 *
 * Our own ticket system, replacing Freshdesk (Matthew, Dec 2026). Members send
 * tickets from the Support Center (and Collection Assistance); the team answers
 * them in the Staff Portal's Tickets screen.
 *
 * Storage: private post type `nab_ticket`.
 *   post_author  the member
 *   post_title   subject
 *   meta _t_cat      category (nab_ticket_categories())
 *   meta _t_status   open | waiting | closed
 *   meta _t_source   support | collections
 *   meta _t_assignee user id of the staff member it is assigned to (0 = nobody)
 *   meta _t_msgs     JSON list of messages:
 *                    { by: user id, role: member|staff, text, time (GMT mysql), note: bool }
 *                    note = internal note, only the team sees it
 * Ticket number shown to people = 1000 + post ID (unique, no counter needed).
 *
 * Status rules: a member message makes the ticket Open; a team reply makes it
 * Waiting on member (or Closed if they choose "Send and close"). Notes change nothing.
 * Emails: the team gets new tickets and member replies (nab_tickets_team_email());
 * the member gets every team reply by email and as a bell notification.
 *
 * The Staff Portal calls these functions; everything it needs is here so a ticket
 * is never lost if the Staff Portal plugin is switched off.
 *
 * @package NAB_Member_Portal
 * @since   1.27.0
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', function () {
    register_post_type( 'nab_ticket', [
        'label'               => 'Support tickets',
        'public'              => false,
        'publicly_queryable'  => false,
        'exclude_from_search' => true,
        'show_ui'             => false,
        'show_in_rest'        => false,
        'supports'            => [ 'title', 'author' ],
        'rewrite'             => false,
        'query_var'           => false,
    ] );
} );

function nab_ticket_categories() {
    return apply_filters( 'nab_ticket_categories', [
        'Cancellation', 'Refund', 'Technical Concern', 'Billing Issue', 'Dispute Query',
        'Credit Report Question', 'Membership Access', 'General Inquiry', 'Collection Assistance',
    ] );
}

/** Status => [ team label, member label ] */
function nab_ticket_statuses() {
    return [
        'open'    => [ 'Open', 'Open' ],
        'waiting' => [ 'Waiting on member', 'Waiting for your reply' ],
        'closed'  => [ 'Closed', 'Closed' ],
    ];
}

/** Where new tickets and member replies are emailed. */
function nab_tickets_team_email() {
    $email = '';
    if ( function_exists( 'get_field' ) && function_exists( 'nab_get_template_url' ) ) {
        $pages = get_pages( [ 'meta_key' => '_wp_page_template', 'meta_value' => 'nab-dashboard', 'number' => 1 ] );
        if ( $pages ) $email = (string) get_field( 'nab_support_email', $pages[0]->ID );
    }
    if ( ! is_email( $email ) ) $email = 'admin@nabsolutions.ca';
    return apply_filters( 'nab_tickets_team_email', $email );
}

function nab_ticket_number( $id ) { return 1000 + (int) $id; }

function nab_ticket_messages( $id ) {
    $m = json_decode( (string) get_post_meta( $id, '_t_msgs', true ), true );
    return is_array( $m ) ? $m : [];
}

/** The ticket post, or null if it isn't one. */
function nab_ticket_post( $id ) {
    $p = get_post( (int) $id );
    return ( $p && $p->post_type === 'nab_ticket' ) ? $p : null;
}

/** Support page link for the member. */
function nab_ticket_member_url() {
    $url = function_exists( 'nab_get_template_url' ) ? nab_get_template_url( 'nab-support' ) : '#';
    return $url && $url !== '#' ? $url : home_url( '/' );
}

/**
 * Create a ticket. Returns the post id, or 0.
 * $args: subject, category, message, source (support|collections)
 */
function nab_ticket_create( $uid, $args ) {
    $uid     = (int) $uid;
    $user    = get_userdata( $uid );
    $subject = mb_substr( sanitize_text_field( (string) ( $args['subject'] ?? '' ) ), 0, 150 );
    $text    = mb_substr( sanitize_textarea_field( (string) ( $args['message'] ?? '' ) ), 0, 10000 );
    $cat     = in_array( $args['category'] ?? '', nab_ticket_categories(), true ) ? $args['category'] : 'General Inquiry';
    $source  = ( $args['source'] ?? '' ) === 'collections' ? 'collections' : 'support';
    if ( ! $user || $subject === '' || $text === '' ) return 0;

    $id = wp_insert_post( [ 'post_type' => 'nab_ticket', 'post_status' => 'publish', 'post_title' => $subject, 'post_content' => '', 'post_author' => $uid ], true );
    if ( is_wp_error( $id ) || ! $id ) return 0;
    update_post_meta( $id, '_t_cat', $cat );
    update_post_meta( $id, '_t_status', 'open' );
    update_post_meta( $id, '_t_source', $source );
    update_post_meta( $id, '_t_assignee', 0 );
    update_post_meta( $id, '_t_msgs', wp_json_encode( [ [ 'by' => $uid, 'role' => 'member', 'text' => $text, 'time' => current_time( 'mysql', true ), 'note' => false ] ] ) );

    $no   = nab_ticket_number( $id );
    $name = trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name;
    if ( function_exists( 'nab_send_membership_email' ) ) {
        nab_send_membership_email(
            nab_tickets_team_email(),
            'New ticket #' . $no . ': ' . $subject,
            '<p><strong>' . esc_html( $name ) . '</strong> (' . esc_html( $user->user_email ) . ') sent a new ' . esc_html( strtolower( $cat ) ) . ' ticket.</p>'
            . '<p><strong>' . esc_html( $subject ) . '</strong></p><p>' . nl2br( esc_html( $text ) ) . '</p>'
            . '<p>Reply in the Staff Portal, Tickets.</p>'
        );
    }
    if ( function_exists( 'nab_add_auto_notification' ) ) {
        nab_add_auto_notification( $uid, 'support', 'Ticket received', 'We got your ticket #' . $no . '. Our team will reply within 1 to 2 business days.' );
    }
    do_action( 'nab_ticket_created', $id );
    return (int) $id;
}

/**
 * Add a message. $role member|staff. $note = internal note (staff only).
 * $close = a team reply that also closes the ticket.
 */
function nab_ticket_add_message( $id, $by, $role, $text, $note = false, $close = false ) {
    $p = nab_ticket_post( $id );
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    $text = mb_substr( sanitize_textarea_field( (string) $text ), 0, 10000 );
    if ( trim( $text ) === '' ) return [ 'error' => 'Please write a message.' ];
    $role = $role === 'staff' ? 'staff' : 'member';
    $note = $role === 'staff' && $note;

    $msgs   = nab_ticket_messages( $p->ID );
    $msgs[] = [ 'by' => (int) $by, 'role' => $role, 'text' => $text, 'time' => current_time( 'mysql', true ), 'note' => (bool) $note ];
    update_post_meta( $p->ID, '_t_msgs', wp_json_encode( array_slice( $msgs, -200 ) ) );

    if ( ! $note ) update_post_meta( $p->ID, '_t_status', $role === 'member' ? 'open' : ( $close ? 'closed' : 'waiting' ) );
    wp_update_post( [ 'ID' => $p->ID ] ); // bumps the modified time, so the list sorts by latest activity

    $no     = nab_ticket_number( $p->ID );
    $member = get_userdata( (int) $p->post_author );
    if ( $role === 'staff' && ! $note && $member && function_exists( 'nab_send_membership_email' ) ) {
        nab_send_membership_email(
            $member->user_email,
            'Reply to your ticket #' . $no . ': ' . $p->post_title,
            '<p>Hi ' . esc_html( $member->first_name ?: 'there' ) . ',</p><p>Our team replied to your ticket:</p>'
            . '<p>' . nl2br( esc_html( $text ) ) . '</p>'
            . '<p>To answer, open the Support Center in your member portal, go to My tickets and reply there: <a href="' . esc_url( nab_ticket_member_url() ) . '">' . esc_html( nab_ticket_member_url() ) . '</a></p>'
        );
    }
    if ( $role === 'staff' && ! $note && $member && function_exists( 'nab_add_auto_notification' ) ) {
        nab_add_auto_notification( $member->ID, 'support', 'Reply to ticket #' . $no, 'Our team replied to "' . $p->post_title . '". See it in the Support Center.' );
    }
    if ( $role === 'member' && function_exists( 'nab_send_membership_email' ) ) {
        $to = [ nab_tickets_team_email() ];
        $as = get_userdata( (int) get_post_meta( $p->ID, '_t_assignee', true ) );
        if ( $as && ! in_array( $as->user_email, $to, true ) ) $to[] = $as->user_email;
        foreach ( $to as $addr ) {
            nab_send_membership_email( $addr, 'Member replied to ticket #' . $no . ': ' . $p->post_title, '<p>' . nl2br( esc_html( $text ) ) . '</p><p>Reply in the Staff Portal, Tickets.</p>' );
        }
    }
    return [ 'message' => $note ? 'Note added.' : 'Sent.' ];
}

/** Change status and/or assignee (team only; callers check permission). */
function nab_ticket_update( $id, $changes ) {
    $p = nab_ticket_post( $id );
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    if ( isset( $changes['status'] ) && array_key_exists( $changes['status'], nab_ticket_statuses() ) ) {
        update_post_meta( $p->ID, '_t_status', $changes['status'] );
    }
    if ( isset( $changes['assignee'] ) ) {
        update_post_meta( $p->ID, '_t_assignee', max( 0, (int) $changes['assignee'] ) );
    }
    wp_update_post( [ 'ID' => $p->ID ] );
    return [ 'message' => 'Saved.' ];
}

/** Recent tickets, newest activity first. Filtering is done here so it works the same everywhere. */
function nab_tickets_recent( $limit = 300, $author = 0 ) {
    $q = [ 'post_type' => 'nab_ticket', 'post_status' => 'publish', 'numberposts' => $limit, 'orderby' => 'modified', 'order' => 'DESC' ];
    if ( $author ) $q['author'] = (int) $author;
    $out = get_posts( $q );
    if ( $author ) $out = array_values( array_filter( $out, function ( $p ) use ( $author ) { return (int) $p->post_author === (int) $author; } ) );
    return $out;
}

/** One ticket as the member or the team sees it. */
function nab_ticket_view( $p, $for = 'member' ) {
    $status = (string) get_post_meta( $p->ID, '_t_status', true ) ?: 'open';
    $labels = nab_ticket_statuses()[ $status ] ?? nab_ticket_statuses()['open'];
    $msgs   = [];
    foreach ( nab_ticket_messages( $p->ID ) as $m ) {
        if ( $for === 'member' && ! empty( $m['note'] ) ) continue;
        $u = get_userdata( (int) $m['by'] );
        if ( $m['role'] === 'staff' ) {
            $who = $for === 'member' ? ( ( $u && $u->first_name ? $u->first_name . ', ' : '' ) . 'NAB Support' ) : ( $u ? ( trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name ) : 'Team member' );
        } else {
            $who = $for === 'member' ? 'You' : ( $u ? ( trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name ) : 'Member' );
        }
        $ts     = strtotime( $m['time'] . ' UTC' );
        $msgs[] = [ 'who' => $who, 'role' => $m['role'], 'text' => (string) $m['text'], 'note' => ! empty( $m['note'] ), 'when' => $ts ? wp_date( 'M j, Y g:i a', $ts ) : '' ];
    }
    $created = strtotime( $p->post_date_gmt . ' UTC' ) ?: time();
    $updated = strtotime( $p->post_modified_gmt . ' UTC' ) ?: $created;
    $view = [
        'id'       => (int) $p->ID,
        'no'       => nab_ticket_number( $p->ID ),
        'subject'  => get_the_title( $p ),
        'category' => (string) get_post_meta( $p->ID, '_t_cat', true ),
        'status'   => $status,
        'label'    => $for === 'member' ? $labels[1] : $labels[0],
        'created'  => wp_date( 'M j, Y', $created ),
        'updated'  => wp_date( 'M j, Y', $updated ),
        'messages' => $msgs,
    ];
    if ( $for === 'staff' ) {
        $m      = get_userdata( (int) $p->post_author );
        $as     = (int) get_post_meta( $p->ID, '_t_assignee', true );
        $waited = $status === 'open' ? max( 0, time() - $updated ) : 0;
        $view  += [
            'memberId'   => (int) $p->post_author,
            'member'     => $m ? ( trim( $m->first_name . ' ' . $m->last_name ) ?: $m->display_name ) : 'Former member',
            'email'      => $m ? $m->user_email : '',
            'source'     => (string) get_post_meta( $p->ID, '_t_source', true ) ?: 'support',
            'assignee'   => $as,
            'updatedTs'  => $updated,
            'waitingFor' => $waited >= DAY_IN_SECONDS ? floor( $waited / DAY_IN_SECONDS ) . 'd' : ( $waited >= HOUR_IN_SECONDS ? floor( $waited / HOUR_IN_SECONDS ) . 'h' : '' ),
        ];
    }
    return $view;
}

/** Counts by status, for badges. */
function nab_tickets_counts() {
    $c = [ 'open' => 0, 'waiting' => 0, 'closed' => 0 ];
    foreach ( nab_tickets_recent( 500 ) as $p ) {
        $s = (string) get_post_meta( $p->ID, '_t_status', true ) ?: 'open';
        if ( isset( $c[ $s ] ) ) $c[ $s ]++;
    }
    return $c;
}

/* ═══════════════════════════════════════════════════════════
   Member AJAX (Support Center). The action names are the old
   Freshdesk ones, so a page still open in a browser keeps working.
   ═══════════════════════════════════════════════════════════ */
function nab_ticket_member_nonce_ok() {
    $n = $_POST['nonce'] ?? ''; // phpcs:ignore
    return wp_verify_nonce( $n, 'nab_freshdesk_action' ) || wp_verify_nonce( $n, 'nab_portal_nonce' );
}

add_action( 'wp_ajax_nab_freshdesk_submit', function () {
    if ( ! nab_ticket_member_nonce_ok() ) wp_send_json_error( [ 'message' => 'Security check failed. Please refresh the page and try again.' ] );
    $uid = get_current_user_id();
    if ( ! $uid ) wp_send_json_error( [ 'message' => 'Please log in again.' ] );
    $in = wp_unslash( $_POST );
    $subject = sanitize_text_field( $in['subject'] ?? '' );
    $message = sanitize_textarea_field( $in['message'] ?? '' );
    $cat     = sanitize_text_field( $in['category'] ?? '' );
    if ( $subject === '' || trim( $message ) === '' || $cat === '' ) wp_send_json_error( [ 'message' => 'Please fill in all fields.' ] );

    $hour = 0;
    foreach ( nab_tickets_recent( 20, $uid ) as $p ) {
        if ( strtotime( $p->post_date_gmt . ' UTC' ) > time() - HOUR_IN_SECONDS ) $hour++;
    }
    if ( $hour >= 5 ) wp_send_json_error( [ 'message' => "You've sent several tickets in the last hour. Our team will reply soon." ] );

    $id = nab_ticket_create( $uid, [ 'subject' => $subject, 'category' => $cat, 'message' => $message, 'source' => 'support' ] );
    if ( ! $id ) wp_send_json_error( [ 'message' => 'Your ticket could not be saved. Please try again.' ] );
    wp_send_json_success( [ 'ticket_id' => nab_ticket_number( $id ), 'id' => $id ] );
} );

add_action( 'wp_ajax_nab_freshdesk_tickets', function () {
    if ( ! nab_ticket_member_nonce_ok() ) wp_send_json_error( [ 'message' => 'Security check failed.' ] );
    $uid = get_current_user_id();
    wp_send_json_success( [ 'tickets' => array_map( function ( $p ) { return nab_ticket_view( $p, 'member' ); }, nab_tickets_recent( 50, $uid ) ) ] );
} );

add_action( 'wp_ajax_nab_ticket_member_reply', function () {
    if ( ! nab_ticket_member_nonce_ok() ) wp_send_json_error( [ 'message' => 'Security check failed. Please refresh the page and try again.' ] );
    $uid = get_current_user_id();
    $p   = nab_ticket_post( absint( $_POST['id'] ?? 0 ) );
    if ( ! $uid || ! $p || (int) $p->post_author !== $uid ) wp_send_json_error( [ 'message' => 'Ticket not found.' ] );
    $r = nab_ticket_add_message( $p->ID, $uid, 'member', wp_unslash( $_POST['message'] ?? '' ) ); // phpcs:ignore -- cleaned in nab_ticket_add_message
    if ( isset( $r['error'] ) ) wp_send_json_error( [ 'message' => $r['error'] ] );
    wp_send_json_success( [ 'ticket' => nab_ticket_view( nab_ticket_post( $p->ID ), 'member' ) ] );
} );
