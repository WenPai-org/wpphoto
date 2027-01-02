<?php
/**
 * Unified offline PHP CLI test runner for WPPhoto.
 *
 * @package WPPhoto
 */

declare( strict_types=1 );

$suites = array(
	__DIR__ . '/smoke.php',
	__DIR__ . '/smoke-plugincore-abilities.php',
	__DIR__ . '/smoke-release-v030.php',
	__DIR__ . '/smoke-intelligence.php',
	__DIR__ . '/unit-golden-template-v0162.php',
	__DIR__ . '/unit-wave7-s2-unlock-gates.php',
	__DIR__ . '/smoke-release-audit-20270102.php',
);

$php_bin = defined( 'PHP_BINARY' ) && '' !== PHP_BINARY ? PHP_BINARY : 'php';
$failed  = 0;

foreach ( $suites as $suite ) {
	$cmd    = escapeshellarg( $php_bin ) . ' ' . escapeshellarg( $suite ) . ' 2>&1';
	$output = array();
	$code   = 0;
	exec( $cmd, $output, $code );
	foreach ( $output as $line ) {
		echo $line . PHP_EOL;
	}
	if ( 0 !== $code ) {
		++$failed;
		fwrite( STDERR, sprintf( "[FAIL] Suite %s exited with %d\n", basename( $suite ), $code ) );
	}
}

exit( $failed > 0 ? 1 : 0 );
