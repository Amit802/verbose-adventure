<?php
/**
 * Support Center tickets (v1.28.0). Freshdesk is gone: tickets live in the
 * NAB Staff Portal plugin (nab-staff-portal/inc/tickets.php), where the
 * Customer Care team answers them. Members open, read and reply here.
 *
 * If the staff portal plugin is off, a new request is emailed to
 * admin@nabsolutions.ca so it is never lost, and the list says tickets are
 * not available right now.
 *
 * AJAX (logged-in members, nonce nab_support_action or nab_portal_nonce):
 *   nab_support_submit   open a ticket
 *   nab_support_tickets  the member's tickets
 *   nab_support_ticket   one ticket with the conversation
 *   nab_support_reply    the member answers on a ticket
 *
 * v1.29.0: members can attach files (proof of charges, redacted statements,
 * screenshots) when they open a ticket or reply: field files[], up to 5,
 * 10 MB each. Checked and stored by the staff portal (inc/ticket-files.php).
 *
 * @package NAB_Member_Portal
 * @since   1.24.0
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Topics on the form (the staff portal uses the same list). */
function nab_support_categories() {
    return [ 'Cancellation', 'Refund', 'Technical Concern', 'Billing Issue', 'Dispute Query', 'Credit Report Question', 'Membership Access', 'General Inquiry' ];
}

function nab_support_ready() {
    return function_exists( 'nab_staff_ticket_create' );
}

function nab_support_check() {
    nocache_headers();
    $nonce = $_POST['nonce'] ?? '';
    if ( ! is_user_logged_in() || ( ! wp_verify_nonce( $nonce, 'nab_support_action' ) && ! wp_verify_nonce( $nonce, 'nab_portal_nonce' ) ) ) {
        wp_send_json_error( [ 'message' => 'Your session has expired. Please refresh the page and try again.' ] );
    }
    return get_current_user_id();
}

add_action( 'wp_ajax_nab_support_submit', function () {
    $uid      = nab_support_check();
    $user     = get_userdata( $uid );
    $in       = wp_unslash( $_POST );
    $first    = sanitize_text_field( $in['first'] ?? '' );
    $last     = sanitize_text_field( $in['last'] ?? '' );
    $email    = sanitize_email( $in['email'] ?? '' ) ?: $user->user_email;
    $category = sanitize_text_field( $in['category'] ?? '' );
    $subject  = sanitize_text_field( $in['subject'] ?? '' );
    $message  = sanitize_textarea_field( $in['message'] ?? '' );

    if ( ! $first || ! $category || ! $subject || ! $message ) wp_send_json_error( [ 'message' => 'Please fill in all fields.' ] );
    if ( ! is_email( $email ) ) wp_send_json_error( [ 'message' => 'Please enter a valid email address.' ] );
    if ( ! in_array( $category, nab_support_categories(), true ) ) $category = 'General Inquiry';

    // Stops double clicks and floods.
    $key = 'nab_support_new_' . $uid;
    if ( (int) get_transient( $key ) >= 5 ) wp_send_json_error( [ 'message' => "You've sent several requests in the last hour. Our team will be in touch soon." ] );
    set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );

    if ( ! nab_support_ready() ) {
        nab_send_membership_email( 'admin@nabsolutions.ca', 'Support request: ' . $subject, '<p><b>' . esc_html( trim( "$first $last" ) ) . '</b> (' . esc_html( $email ) . ') sent a request from the Support Center. The staff portal is switched off, so it came by email.</p><p><b>Topic:</b> ' . esc_html( $category ) . '<br><b>Subject:</b> ' . esc_html( $subject ) . '</p><p>' . nl2br( esc_html( $message ) ) . '</p>' );
        wp_send_json_success( [ 'ticket_id' => 0, 'message' => 'Request sent. Our team will reply by email within 1 to 2 business days.' ] );
    }

    $up = function_exists( 'nab_staff_ticket_take_files' ) ? nab_staff_ticket_take_files() : [ 'files' => [] ];
    if ( isset( $up['error'] ) ) {
        set_transient( $key, max( 0, (int) get_transient( $key ) - 1 ), HOUR_IN_SECONDS );
        wp_send_json_error( [ 'message' => $up['error'] ] );
    }
    $r = nab_staff_ticket_create( [
        'files' => $up['files'],
        'email' => $email, 'name' => trim( "$first $last" ), 'subject' => $subject, 'message' => $message,
        'category' => $category, 'priority' => 'normal', 'member' => $uid, 'source' => 'portal',
    ] );
    if ( isset( $r['error'] ) ) wp_send_json_error( [ 'message' => $r['error'] ] );

    if ( function_exists( 'nab_add_auto_notification' ) ) {
        nab_add_auto_notification( $uid, 'support', 'Ticket #' . $r['num'] . ' received', "Your ticket #{$r['num']} has been sent. We'll reply within 1 to 2 business days.", MINUTE_IN_SECONDS );
    }
    wp_send_json_success( [ 'ticket_id' => $r['num'] ] );
} );

add_action( 'wp_ajax_nab_support_tickets', function () {
    $uid = nab_support_check();
    if ( ! nab_support_ready() ) wp_send_json_error( [ 'message' => 'Your tickets can\'t be shown right now. Please email us if you need help.' ] );
    wp_send_json_success( [ 'tickets' => nab_staff_ticket_member_list( $uid ) ] );
} );

add_action( 'wp_ajax_nab_support_ticket', function () {
    $uid = nab_support_check();
    if ( ! nab_support_ready() ) wp_send_json_error( [ 'message' => 'This ticket can\'t be shown right now.' ] );
    $t = nab_staff_ticket_member_get( $uid, absint( $_POST['num'] ?? 0 ) );
    if ( ! $t ) wp_send_json_error( [ 'message' => 'Ticket not found.' ] );
    wp_send_json_success( [ 'ticket' => $t ] );
} );

add_action( 'wp_ajax_nab_support_reply', function () {
    $uid = nab_support_check();
    if ( ! nab_support_ready() ) wp_send_json_error( [ 'message' => 'Replies can\'t be sent right now. Please email us.' ] );
    $r = nab_staff_ticket_member_reply( $uid, absint( $_POST['num'] ?? 0 ), wp_unslash( $_POST['text'] ?? '' ), true );
    if ( isset( $r['error'] ) ) wp_send_json_error( [ 'message' => $r['error'] ] );
    wp_send_json_success( $r );
} );
