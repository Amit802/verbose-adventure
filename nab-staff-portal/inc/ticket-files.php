<?php
/**
 * Files on tickets (v2.1.0). Members attach proof (charges, redacted bank
 * statements, screenshots) when they open a ticket or reply; staff can attach
 * files to a reply or an internal note.
 *
 * Files are stored in the private staff folder (uploads/nab-staff-docs/tickets,
 * closed to the web) under random names, and are only ever sent through PHP:
 *   staff:   admin-ajax.php?action=nab_staff_ticket_file   (anyone with the staff portal)
 *   members: admin-ajax.php?action=nab_staff_member_file   (only their own ticket, and
 *            never a file on an internal note)
 *
 * Ticket meta _files: [ file id => [ name, stored, ext, size, time ] ].
 * A thread entry lists its file ids in 'files'.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const NAB_STAFF_TICKET_FILE_MAX   = 10 * 1024 * 1024;
const NAB_STAFF_TICKET_FILES_EACH = 5;

/** Allowed types: extension => content type. */
function nab_staff_ticket_file_types() {
    return [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'heic' => 'image/heic',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv'  => 'text/csv; charset=utf-8',
        'txt'  => 'text/plain; charset=utf-8',
    ];
}

/** The smaller of 10 MB and what the server accepts. */
function nab_staff_ticket_file_max() {
    $server = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
    return $server > 0 ? min( NAB_STAFF_TICKET_FILE_MAX, $server ) : NAB_STAFF_TICKET_FILE_MAX;
}

function nab_staff_ticket_file_size_label( $bytes ) {
    return $bytes >= 1048576 ? round( $bytes / 1048576, 1 ) . ' MB' : max( 1, round( $bytes / 1024 ) ) . ' KB';
}

function nab_staff_ticket_files_dir() {
    $dir = nab_staff_docs_dir() . '/tickets';
    if ( ! is_dir( $dir ) ) wp_mkdir_p( $dir );
    if ( ! file_exists( $dir . '/index.php' ) ) @file_put_contents( $dir . '/index.php', "<?php // Silence.\n" );
    return $dir;
}

/** Does the file's content match its extension? (Stops renamed scripts and the like.) */
function nab_staff_ticket_file_looks_right( $path, $ext ) {
    $head = (string) @file_get_contents( $path, false, null, 0, 16 );
    switch ( $ext ) {
        case 'pdf':  return strpos( $head, '%PDF' ) === 0;
        case 'jpg':
        case 'jpeg': return strpos( $head, "\xFF\xD8\xFF" ) === 0;
        case 'png':  return strpos( $head, "\x89PNG" ) === 0;
        case 'webp': return strpos( $head, 'RIFF' ) === 0 && substr( $head, 8, 4 ) === 'WEBP';
        case 'heic': return substr( $head, 4, 4 ) === 'ftyp';
        case 'docx':
        case 'xlsx': return strpos( $head, "PK\x03\x04" ) === 0;
        case 'doc':
        case 'xls':  return strpos( $head, "\xD0\xCF\x11\xE0" ) === 0;
        default:
            $sample = (string) @file_get_contents( $path, false, null, 0, 4096 );
            return strpos( $sample, "\0" ) === false && stripos( $sample, '<?php' ) === false;
    }
}

/**
 * Take the files sent with a message ($_FILES['files'], several allowed).
 * Returns [ 'files' => [ id => meta ] ] (empty if none were sent) or [ 'error' ].
 * Nothing is kept when any file is refused.
 */
function nab_staff_ticket_take_files( $field = 'files' ) {
    $f = $_FILES[ $field ] ?? null;
    if ( ! $f || ! isset( $f['name'] ) ) return [ 'files' => [] ];
    $list = [];
    if ( is_array( $f['name'] ) ) {
        foreach ( array_keys( $f['name'] ) as $i ) {
            $list[] = [ 'name' => $f['name'][ $i ], 'tmp_name' => $f['tmp_name'][ $i ], 'size' => $f['size'][ $i ], 'error' => $f['error'][ $i ] ];
        }
    } else {
        $list[] = $f;
    }
    $list = array_values( array_filter( $list, function ( $x ) { return (int) $x['error'] !== UPLOAD_ERR_NO_FILE && (string) $x['name'] !== ''; } ) );
    if ( ! $list ) return [ 'files' => [] ];
    if ( count( $list ) > NAB_STAFF_TICKET_FILES_EACH ) return [ 'error' => 'Please attach up to ' . NAB_STAFF_TICKET_FILES_EACH . ' files at a time.' ];

    $max   = nab_staff_ticket_file_max();
    $types = nab_staff_ticket_file_types();
    $big   = 'is bigger than ' . nab_staff_ticket_file_size_label( $max ) . '. Please send a smaller file, or a photo or screenshot of the page that matters.';
    foreach ( $list as $x ) {
        $name = (string) $x['name'];
        $err  = (int) $x['error'];
        if ( in_array( $err, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) return [ 'error' => '"' . $name . '" ' . $big ];
        if ( $err ) return [ 'error' => '"' . $name . '" could not be uploaded. Please try again.' ];
        $ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        if ( ! isset( $types[ $ext ] ) ) return [ 'error' => '"' . $name . '" can\'t be attached. Please send a PDF, a photo (JPG, PNG, HEIC), or a Word, Excel or CSV file.' ];
        if ( (int) $x['size'] > $max ) return [ 'error' => '"' . $name . '" ' . $big ];
        if ( ! is_uploaded_file( $x['tmp_name'] ) ) return [ 'error' => '"' . $name . '" could not be uploaded. Please try again.' ];
        if ( ! nab_staff_ticket_file_looks_right( $x['tmp_name'], $ext ) ) return [ 'error' => '"' . $name . '" doesn\'t look like a real .' . $ext . ' file. Please save it again and attach it.' ];
    }

    $dir = nab_staff_ticket_files_dir();
    $out = [];
    foreach ( $list as $x ) {
        $ext    = strtolower( pathinfo( (string) $x['name'], PATHINFO_EXTENSION ) );
        $stored = wp_generate_password( 32, false, false ) . '.' . $ext;
        if ( ! @move_uploaded_file( $x['tmp_name'], $dir . '/' . $stored ) ) {
            nab_staff_ticket_drop_files( $out );
            return [ 'error' => 'The files could not be saved. Please try again.' ];
        }
        $clean = sanitize_file_name( (string) $x['name'] ) ?: 'file.' . $ext;
        $out[ strtolower( wp_generate_password( 12, false, false ) ) ] = [ 'name' => mb_substr( $clean, 0, 120 ), 'stored' => $stored, 'ext' => $ext, 'size' => (int) $x['size'], 'time' => time() ];
    }
    return [ 'files' => $out ];
}

/** Remove stored files (a ticket that failed to save, or a deleted ticket). */
function nab_staff_ticket_drop_files( $files ) {
    foreach ( (array) $files as $f ) {
        if ( ! empty( $f['stored'] ) ) @unlink( nab_staff_ticket_files_dir() . '/' . basename( $f['stored'] ) );
    }
}

/** Save the files on the ticket; returns their ids for the thread entry. */
function nab_staff_ticket_keep_files( $id, $files ) {
    if ( ! $files ) return [];
    $all = get_post_meta( $id, '_files', true );
    $all = ( is_array( $all ) ? $all : [] ) + $files;
    update_post_meta( $id, '_files', $all );
    return array_keys( $files );
}

/** Files of one thread entry, for display. $who = staff | member. */
function nab_staff_ticket_entry_files( $id, $entry, $who, $num = 0 ) {
    if ( empty( $entry['files'] ) ) return [];
    $all = get_post_meta( $id, '_files', true );
    $out = [];
    foreach ( (array) $entry['files'] as $fid ) {
        if ( empty( $all[ $fid ] ) ) continue;
        $f     = $all[ $fid ];
        $out[] = [
            'name'  => $f['name'],
            'size'  => nab_staff_ticket_file_size_label( (int) $f['size'] ),
            'image' => in_array( $f['ext'], [ 'jpg', 'jpeg', 'png', 'webp' ], true ),
            'url'   => $who === 'member' ? nab_staff_member_file_url( $num, $fid ) : nab_staff_ticket_file_url( $id, $fid ),
        ];
    }
    return $out;
}

/** Plain list of file names, for emails and the AI. */
function nab_staff_ticket_file_names( $files ) {
    return implode( ', ', array_map( function ( $f ) { return $f['name']; }, (array) $files ) );
}

function nab_staff_ticket_file_url( $id, $fid ) {
    return wp_nonce_url( add_query_arg( [ 'action' => 'nab_staff_ticket_file', 'id' => (int) $id, 'f' => $fid ], admin_url( 'admin-ajax.php' ) ), 'nab_staff_ticket_file' );
}

function nab_staff_member_file_url( $num, $fid ) {
    return wp_nonce_url( add_query_arg( [ 'action' => 'nab_staff_member_file', 'ticket' => (int) $num, 'f' => $fid ], admin_url( 'admin-ajax.php' ) ), 'nab_staff_member_file' );
}

/** Send a file. PDFs and photos open in the browser, everything else downloads. */
function nab_staff_ticket_file_send( $id, $fid ) {
    $all  = get_post_meta( $id, '_files', true );
    $f    = is_array( $all ) && isset( $all[ $fid ] ) ? $all[ $fid ] : null;
    $path = $f ? nab_staff_ticket_files_dir() . '/' . basename( $f['stored'] ) : '';
    if ( ! $path || ! is_file( $path ) ) wp_die( 'File not found.', 404 );
    $types  = nab_staff_ticket_file_types();
    $inline = in_array( $f['ext'], [ 'pdf', 'jpg', 'jpeg', 'png', 'webp' ], true );
    $name   = str_replace( [ '"', "\r", "\n" ], '', $f['name'] );
    nocache_headers();
    header( 'Content-Type: ' . ( $types[ $f['ext'] ] ?? 'application/octet-stream' ) );
    header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' );
    header( 'Content-Length: ' . filesize( $path ) );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Content-Security-Policy: sandbox' );
    readfile( $path );
    exit;
}

/** Is this file on an entry the member may see (their own message or our reply)? */
function nab_staff_ticket_file_member_can( $id, $fid ) {
    foreach ( nab_staff_ticket_thread( $id ) as $e ) {
        if ( in_array( $e['t'], [ 'member', 'staff' ], true ) && in_array( $fid, (array) ( $e['files'] ?? [] ), true ) ) return true;
    }
    return false;
}

add_action( 'wp_ajax_nab_staff_ticket_file', function () {
    if ( ! nab_staff_can( 'use' ) || ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'nab_staff_ticket_file' ) ) wp_die( 'You don\'t have permission to open this file.', 403 );
    $p = get_post( absint( $_GET['id'] ?? 0 ) );
    if ( ! $p || $p->post_type !== 'nab_staff_ticket' || $p->post_status !== 'publish' ) wp_die( 'File not found.', 404 );
    nab_staff_ticket_file_send( $p->ID, sanitize_key( $_GET['f'] ?? '' ) );
} );

add_action( 'wp_ajax_nab_staff_member_file', function () {
    if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'nab_staff_member_file' ) ) wp_die( 'This link has expired. Please open the ticket again.', 403 );
    $uid = get_current_user_id();
    $p   = nab_staff_ticket_by_num( absint( $_GET['ticket'] ?? 0 ) );
    $fid = sanitize_key( $_GET['f'] ?? '' );
    if ( ! nab_staff_ticket_owned( $p, $uid ) || ! nab_staff_ticket_file_member_can( $p->ID, $fid ) ) wp_die( 'File not found.', 404 );
    nab_staff_ticket_file_send( $p->ID, $fid );
} );
