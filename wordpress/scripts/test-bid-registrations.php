<?php
/**
 * Read-only smoke test against the local WordPress copy, with or without entries.
 * docker compose exec -T wordpress php < scripts/test-bid-registrations.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'WP_ADMIN', true );
require '/var/www/html/wp-load.php';

if ( 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Run only on the local copy.' );
}

function check_bid_view( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$_GET = array();
check_bid_view( '2027' === zdw_bid_admin_active_year(), 'Expected 2027 on first load.' );
check_bid_view( ! zdw_bid_admin_can_export(), 'Anonymous exports must be disabled.' );
foreach ( array( 'post_status' => 'trash', 'author' => '1', 'bid_year' => '' ) as $key => $value ) {
	$_GET = array( $key => $value );
	check_bid_view( 'all' === zdw_bid_admin_active_year(), "Unexpected year filter for $key." );
}

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( $admins[0] );
check_bid_view( zdw_bid_admin_can_export(), 'Administrator cannot export.' );

$counts = array();
foreach ( array( '2027', 'legacy', 'all' ) as $year ) {
	$_GET = array( 'bid_year' => $year );
	// The admin list filter runs only for the main query.
	$GLOBALS['wp_the_query'] = new WP_Query();
	$query = $GLOBALS['wp_the_query'];
	$query->query( array( 'post_type' => 'registrace', 'posts_per_page' => 10 ) );
	$counts[ $year ] = $query->found_posts;
	foreach ( $query->posts as $entry ) {
		$current = $entry->post_date >= '2026-11-01 00:00:00';
		check_bid_view( 'all' === $year || $current === ( '2027' === $year ), "Wrong entry in $year." );
	}
	$views = apply_filters( 'views_edit-registrace', array() );
	$key   = 'all' === $year ? 'all' : 'bid_' . $year;
	check_bid_view( str_contains( $views[ $key ], 'aria-current="page"' ), "Inactive tab for $year." );
	check_bid_view( str_contains( $views[ $key ], '(' . number_format_i18n( $counts[ $year ] ) . ')' ), "Wrong count for $year." );
}
check_bid_view( $counts['all'] === $counts['2027'] + $counts['legacy'], 'Year totals disagree.' );
echo "Registration views OK\n";
