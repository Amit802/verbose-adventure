<?php
// Test helper: the team replies to a ticket, as the Staff Portal would. php ticket-staff-reply.php <id> "<text>"
require __DIR__ . '/wp.php';
require dirname( __DIR__, 2 ) . '/nab-member-portal/inc/tickets.php';
$r = nab_ticket_add_message( (int) $argv[1], 3, 'staff', $argv[2] ?? 'Thanks, we have fixed it.' );
echo json_encode( $r );
