<?php
$uri = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$P   = dirname( __DIR__, 3 ) . '/nab-staff-portal';
if ( strpos( $uri, '/plug/' ) === 0 ) { $f = $P . substr( $uri, 5 ); $t = [ 'css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2' ]; if ( is_file( $f ) ) { header( 'Content-Type: ' . ( $t[ pathinfo( $f, PATHINFO_EXTENSION ) ] ?? 'text/plain' ) ); readfile( $f ); } return true; }
if ( strpos( $uri, '/fx/' ) === 0 ) { $f = __DIR__ . '/fixtures/' . basename( $uri ); if ( is_file( $f ) ) { header( 'Content-Type: ' . ( substr( $f, -4 ) === '.svg' ? 'image/svg+xml' : 'image/png' ) ); readfile( $f ); } return true; }
if ( strpos( $uri, '/up/' ) === 0 ) { $f = __DIR__ . '/uploads/' . substr( $uri, 4 ); if ( is_file( $f ) && strpos( realpath( $f ), __DIR__ . '/uploads/nab-staff-brand/' ) === 0 ) { header( 'Content-Type: image/png' ); readfile( $f ); } else http_response_code( 404 ); return true; }
if ( $uri === '/login' ) { setcookie( 'as', (string) (int) ( $_GET['as'] ?? 0 ), 0, '/' ); header( 'Location: /staff/' . ( $_GET['to'] ?? '' ) ); return true; }
if ( $uri === '/reset' ) { @unlink( __DIR__ . '/state.json' ); array_map( 'unlink', array_merge( glob( __DIR__ . '/uploads/nab-staff-docs/*' ) ?: [], glob( __DIR__ . '/uploads/nab-staff-brand/*' ) ?: [] ) ); echo 'ok'; return true; }
require __DIR__ . '/wp.php';
if ( ! $GLOBALS['S'] ) { require __DIR__ . '/seed.php'; save_state(); }
// The tickets live in the member portal; load just that file (the staff portal uses it).
require dirname( __DIR__, 3 ) . '/nab-member-portal/inc/tickets.php';
require $P . '/nab-staff-portal.php';
do_action( 'init' );
if ( $uri === '/make-ticket' ) { echo nab_ticket_create( (int) ( $_GET['u'] ?? 10 ), [ 'subject' => $_GET['s'] ?? 'Charged twice this week', 'category' => $_GET['c'] ?? 'Billing Issue', 'message' => $_GET['m'] ?? 'Hi, I was charged twice this week. Can you check please?' ] ); exit; }
try {
  if ( $uri === '/wp-admin/admin-ajax.php' ) { do_action( 'wp_ajax_' . ( $_REQUEST['action'] ?? '' ) ); exit; }
  $u = trim( $uri, '/' );
  if ( $u === 'staff' ) $GLOBALS['QV'] = 'home'; elseif ( preg_match( '#^staff/([a-z0-9-]+)$#', $u, $m ) ) $GLOBALS['QV'] = $m[1];
  do_action( 'template_redirect' );
  echo 'not a staff page';
} catch ( Stop $e ) {}
