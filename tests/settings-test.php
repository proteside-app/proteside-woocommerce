<?php
/**
 * Checks the plan name shown in the connection status.
 *
 * Run: php tests/settings-test.php
 *
 * @package Proteside_For_WooCommerce
 */

require_once __DIR__ . '/wp-stubs.php';

$cases = array(
	'essential'     => 'Store',
	'business_50k'  => 'Business 50K',
	'business_500k' => 'Business 500K',
	'enterprise'    => 'Enterprise',
	'some_new_plan' => 'Some new plan',
	"business_50k\n" => "Business 50k\n",
);
foreach ( $cases as $id => $expected ) {
	$got = Proteside_Settings::plan_label( $id );
	if ( $expected !== $got ) {
		echo 'FAIL ', json_encode( $id ), ' => ', json_encode( $got ), PHP_EOL;
		exit( 1 );
	}
}
echo 'All ', count( $cases ), ' assertions passed.', PHP_EOL;
