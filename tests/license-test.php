<?php
/**
 * Checks the entitlement decision table in Proteside_License::decide() (only HTTP 200 and 401 change the decision; 429/5xx/timeouts keep the previous state, with a 48-hour tolerance after the last success) and the
 * state transitions in update_from_api() / update_from_config().
 *
 * Run: php tests/license-test.php
 *
 * @package Proteside_For_WooCommerce
 */

require_once __DIR__ . '/wp-stubs.php';

$now = 1_800_000_000;
$h   = HOUR_IN_SECONDS;

/**
 * Build a state array.
 *
 * @param string $definitive Last definitive status.
 * @param string $status     Current status.
 * @param int    $last_ok    last_success_at.
 * @return array
 */
function ps_state( $definitive, $status, $last_ok ) {
	return array(
		'definitive_status' => $definitive,
		'status'            => $status,
		'last_success_at'   => $last_ok,
	);
}

// Decision table.
ps_assert( true === Proteside_License::decide( ps_state( 'active', 'active', $now - $h ), $now ), 'active + API ok => inject' );
ps_assert( true === Proteside_License::decide( ps_state( 'grace', 'grace', $now - $h ), $now ), 'grace + API ok => inject' );
ps_assert( false === Proteside_License::decide( ps_state( 'suspended', 'suspended', $now - $h ), $now ), 'suspended => no' );
ps_assert( false === Proteside_License::decide( ps_state( 'inactive', 'inactive', $now - $h ), $now ), 'inactive => no' );
ps_assert( false === Proteside_License::decide( ps_state( 'invalid', 'invalid', $now - $h ), $now ), 'invalid => no' );
ps_assert( false === Proteside_License::decide( ps_state( 'unknown', 'connection_error', 0 ), $now ), 'never validated + unavailable => no (fail-closed)' );
ps_assert( false === Proteside_License::decide( ps_state( 'unknown', 'unknown', 0 ), $now ), 'never validated => no' );
ps_assert( true === Proteside_License::decide( ps_state( 'active', 'connection_error', $now - 47 * $h ), $now ), 'active, unavailable, 47 h => inject (tolerance)' );
ps_assert( true === Proteside_License::decide( ps_state( 'grace', 'connection_error', $now - 48 * $h ), $now ), 'grace, unavailable, exactly 48 h => inject' );
ps_assert( false === Proteside_License::decide( ps_state( 'active', 'connection_error', $now - 48 * $h - 1 ), $now ), 'active, unavailable, 48 h + 1 s => no' );
ps_assert( false === Proteside_License::decide( ps_state( 'suspended', 'connection_error', $now - $h ), $now ), 'suspended, unavailable => no (tolerance only for active/grace)' );

// Transitions through update_from_api().
$lic = new Proteside_License();
$lic->reset();

ps_assert( false === $lic->is_active_for_injection(), 'fresh install => inactive' );

$lic->update_from_api(
	array(
		'transient' => true,
		'http'      => 0,
		'message'   => 'cURL error 28',
	)
);
ps_assert( false === $lic->is_active_for_injection(), 'first call transient => still inactive (never validated)' );
ps_assert( 'connection_error' === $lic->get()['status'] && 'unknown' === $lic->get()['definitive_status'], 'transient marks connection_error without a definitive status' );

$lic->update_from_api(
	array(
		'transient'       => false,
		'http'            => 200,
		'active'          => true,
		'status'          => 'active',
		'plan'            => 'essential',
		'cdn_base'        => 'https://cdn.proteside.com/v1',
		'domain_mismatch' => true,
	)
);
$state = $lic->get();
ps_assert( true === $lic->is_active_for_injection(), '200 active => inject' );
ps_assert( 'active' === $state['definitive_status'] && $state['last_success_at'] > 0, 'definitive status + last_success_at stamped' );
ps_assert( true === $state['domain_mismatch'], 'domainMismatch stored as advisory flag' );

$lic->update_from_api(
	array(
		'transient' => false,
		'http'      => 200,
		'active'    => true,
		'status'    => 'active',
		'cdn_base'  => 'https://evil.example/v1',
	)
);
ps_assert( 'https://cdn.proteside.com/v1' === $lic->get()['cdn_base'], 'cdnBase outside Proteside domains is ignored' );

$lic->update_from_config(
	array(
		'ok'      => true,
		'rules'   => array(
			array( 'type' => 'block', 'target' => 'domain', 'value' => 'evil.example' ),
			array( 'type' => 'bogus', 'target' => 'domain', 'value' => 'x' ),
		),
		'gtm'     => array( 'GTM-ABCDE', 'nope' ),
		'channel' => 'latest',
	)
);
$state = $lic->get();
ps_assert( 1 === count( $state['inline_rules'] ) && array( 'GTM-ABCDE' ) === $state['inline_gtm'], 'config stored filtered' );
ps_assert( 'latest' === $state['channel'] && $state['config_checked_at'] > 0, 'channel + config_checked_at stored' );

$lic->update_from_config(
	array(
		'ok'      => false,
		'message' => 'HTTP 503',
	)
);
$state = $lic->get();
ps_assert( 1 === count( $state['inline_rules'] ) && 'latest' === $state['channel'], 'failed config fetch keeps previous rules and channel' );
ps_assert( 'HTTP 503' === $state['config_message'], 'failed config fetch records its message' );

$lic->update_from_api(
	array(
		'transient' => true,
		'http'      => 503,
		'message'   => 'HTTP 503',
	)
);
ps_assert( true === $lic->is_active_for_injection(), 'active then 503 => still inject (within 48 h)' );
ps_assert( true === $lic->is_in_tolerance(), 'is_in_tolerance() reports the tolerance window' );
ps_assert( false === $lic->is_active_for_injection( time() + 48 * $h + 5 ), 'same state 48 h + 5 s later => no longer injects' );

$lic->update_from_api(
	array(
		'transient' => false,
		'http'      => 200,
		'active'    => false,
		'status'    => 'suspended',
	)
);
$state = $lic->get();
ps_assert( false === $lic->is_active_for_injection(), '200 suspended => stop' );
ps_assert( array() === $state['inline_rules'] && array() === $state['inline_gtm'], 'losing entitlement clears cached inline rules' );

$lic->update_from_api(
	array(
		'transient' => false,
		'http'      => 401,
		'active'    => false,
		'status'    => 'invalid',
	)
);
ps_assert( 'invalid' === $lic->get()['definitive_status'] && false === $lic->is_active_for_injection(), '401 => invalid, stop' );

$lic->update_from_api(
	array(
		'transient' => false,
		'http'      => 200,
		'active'    => false,
		'status'    => 'inactive',
	)
);
ps_assert( 'inactive' === $lic->get()['status'] && false === $lic->is_active_for_injection(), 'inactive status is recognised and stops injection' );

// Upgrade path from 1.0.x state (no definitive_status key).
update_option(
	'proteside_license',
	array(
		'status'          => 'active',
		'active'          => true,
		'last_success_at' => time() - $h,
	)
);
ps_assert( true === $lic->is_active_for_injection(), '1.0.x stored state (active) still injects after upgrade' );

echo "\nAll {$GLOBALS['ps_passed']} assertions passed.\n";
