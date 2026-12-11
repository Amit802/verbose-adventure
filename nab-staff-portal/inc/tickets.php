<?php
/**
 * Tickets screen (v1.5.0): the team answers member tickets here.
 *
 * The tickets themselves live in the member portal (inc/tickets.php there,
 * post type nab_ticket), so a ticket is never lost if this plugin is off.
 * This file is the staff side: list, open, reply, add an internal note,
 * change the status and assign. Everyone on the team can do all of it.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function nab_staff_tickets_ready() {
    return function_exists( 'nab_ticket_view' ) && function_exists( 'nab_tickets_recent' );
}

/** Open tickets, for the sidebar badge and Home. */
function nab_staff_tickets_open_count() {
    if ( ! nab_staff_tickets_ready() ) return 0;
    $c = nab_tickets_counts();
    return (int) $c['open'];
}

/** The team, for the Assign menu. */
function nab_staff_tickets_team() {
    return array_map( function ( $p ) { return [ 'id' => $p['id'], 'name' => $p['name'] ]; }, nab_staff_team() );
}

/** List view: no messages, plus a short preview of the latest one. */
function nab_staff_ticket_row( $p ) {
    $v    = nab_ticket_view( $p, 'staff' );
    $last = end( $v['messages'] );
    $v['preview']  = $last ? ( $last['note'] ? 'Note: ' : ( $last['role'] === 'staff' ? 'You: ' : '' ) ) . mb_substr( preg_replace( '/\s+/', ' ', $last['text'] ), 0, 120 ) : '';
    $v['count']    = count( $v['messages'] );
    $v['lastRole'] = $last ? $last['role'] : 'member';
    unset( $v['messages'] );
    return $v;
}

function nab_staff_ticket_list() {
    if ( ! nab_staff_tickets_ready() ) return [ 'error' => 'The member portal plugin is needed for tickets.' ];
    $rows = array_map( 'nab_staff_ticket_row', nab_tickets_recent( 300 ) );
    return [ 'tickets' => $rows, 'counts' => nab_tickets_counts() ];
}

function nab_staff_ticket_get() {
    if ( ! nab_staff_tickets_ready() ) return [ 'error' => 'The member portal plugin is needed for tickets.' ];
    $p = nab_ticket_post( absint( $_POST['id'] ?? 0 ) );
    if ( ! $p ) return [ 'error' => 'Ticket not found.' ];
    return [ 'ticket' => nab_ticket_view( $p, 'staff' ) ];
}

function nab_staff_ticket_reply() {
    if ( ! nab_staff_tickets_ready() ) return [ 'error' => 'The member portal plugin is needed for tickets.' ];
    $id = absint( $_POST['id'] ?? 0 );
    $r  = nab_ticket_add_message( $id, get_current_user_id(), 'staff', wp_unslash( $_POST['text'] ?? '' ), ! empty( $_POST['note'] ), ! empty( $_POST['close'] ) ); // phpcs:ignore -- cleaned in nab_ticket_add_message
    if ( isset( $r['error'] ) ) return $r;
    // Whoever answers an unassigned ticket takes it.
    if ( empty( $_POST['note'] ) && ! (int) get_post_meta( $id, '_t_assignee', true ) ) nab_ticket_update( $id, [ 'assignee' => get_current_user_id() ] );
    return [ 'message' => $r['message'], 'ticket' => nab_ticket_view( nab_ticket_post( $id ), 'staff' ) ];
}

function nab_staff_ticket_update() {
    if ( ! nab_staff_tickets_ready() ) return [ 'error' => 'The member portal plugin is needed for tickets.' ];
    $id      = absint( $_POST['id'] ?? 0 );
    $changes = [];
    if ( isset( $_POST['status'] ) ) $changes['status'] = sanitize_key( $_POST['status'] );
    if ( isset( $_POST['assignee'] ) ) {
        $a = absint( $_POST['assignee'] );
        if ( $a && ! in_array( $a, array_column( nab_staff_tickets_team(), 'id' ), true ) ) return [ 'error' => 'That person isn\'t on the team.' ];
        $changes['assignee'] = $a;
    }
    $r = nab_ticket_update( $id, $changes );
    if ( isset( $r['error'] ) ) return $r;
    return [ 'message' => 'Saved.', 'ticket' => nab_ticket_view( nab_ticket_post( $id ), 'staff' ) ];
}
