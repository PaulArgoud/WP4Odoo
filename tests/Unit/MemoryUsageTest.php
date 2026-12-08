<?php
declare( strict_types=1 );

namespace WP4Odoo\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use WP4Odoo\Memory_Usage;

/**
 * Unit tests for the PHP memory headroom report.
 */
#[CoversClass( Memory_Usage::class )]
class MemoryUsageTest extends TestCase {

	private string $original_limit;

	protected function setUp(): void {
		$GLOBALS['_wp_options'] = [];
		$this->original_limit   = (string) ini_get( 'memory_limit' );
	}

	protected function tearDown(): void {
		ini_set( 'memory_limit', $this->original_limit );
	}

	public function test_limit_bytes_reads_the_php_limit(): void {
		ini_set( 'memory_limit', '2048M' );
		$this->assertSame( 2048 * MB_IN_BYTES, Memory_Usage::limit_bytes() );

		ini_set( 'memory_limit', '-1' );
		$this->assertSame( -1, Memory_Usage::limit_bytes() );
	}

	public function test_no_sync_run_recorded_yet(): void {
		$this->assertNull( Memory_Usage::last_sync_run() );
	}

	public function test_record_sync_run_stores_whole_megabytes(): void {
		ini_set( 'memory_limit', '2048M' );
		Memory_Usage::record_sync_run( false );

		$run = Memory_Usage::last_sync_run();
		$this->assertNotNull( $run );
		$this->assertSame( 2048, $run['limit_mb'] );
		$this->assertSame( (int) round( memory_get_peak_usage( true ) / MB_IN_BYTES ), $run['peak_mb'] );
		$this->assertFalse( $run['skipped'] );
	}

	public function test_record_sync_run_keeps_unlimited(): void {
		ini_set( 'memory_limit', '-1' );
		Memory_Usage::record_sync_run( false );

		$this->assertSame( -1, Memory_Usage::last_sync_run()['limit_mb'] );
	}

	public function test_ok_with_plenty_of_headroom(): void {
		$result = Memory_Usage::assess( 50 * MB_IN_BYTES, 256 * MB_IN_BYTES );

		$this->assertSame( 'ok', $result['status'] );
		$this->assertStringContainsString( '50 MB of 256 MB', $result['detail'] );
	}

	public function test_unlimited_is_never_low(): void {
		$result = Memory_Usage::assess( 900 * MB_IN_BYTES, -1 );

		$this->assertSame( 'ok', $result['status'] );
		$this->assertStringContainsString( 'unlimited', $result['detail'] );
	}

	public function test_warning_when_this_request_is_near_the_limit(): void {
		// WordPress 7.2 + WooCommerce in WP-CLI: ~127 MB of a 128M limit.
		$result = Memory_Usage::assess( 127 * MB_IN_BYTES, 128 * MB_IN_BYTES );

		$this->assertSame( 'warning', $result['status'] );
		$this->assertStringContainsString( 'WP_MEMORY_LIMIT', $result['detail'] );
	}

	public function test_warning_when_the_last_sync_run_was_near_its_limit(): void {
		$GLOBALS['_wp_options'][ Memory_Usage::OPTION ] = [ 'peak_mb' => 100, 'limit_mb' => 128, 'skipped' => false ];

		$result = Memory_Usage::assess( 60 * MB_IN_BYTES, 256 * MB_IN_BYTES );

		$this->assertSame( 'warning', $result['status'] );
		$this->assertStringContainsString( 'Last sync run: 100 MB of 128 MB', $result['detail'] );
	}

	public function test_error_when_the_last_sync_run_was_skipped(): void {
		$GLOBALS['_wp_options'][ Memory_Usage::OPTION ] = [ 'peak_mb' => 110, 'limit_mb' => 128, 'skipped' => true ];

		$result = Memory_Usage::assess( 60 * MB_IN_BYTES, 256 * MB_IN_BYTES );

		$this->assertSame( 'error', $result['status'] );
		$this->assertStringContainsString( 'skipped', $result['detail'] );
	}

	public function test_malformed_option_is_ignored(): void {
		$GLOBALS['_wp_options'][ Memory_Usage::OPTION ] = 'garbage';

		$this->assertNull( Memory_Usage::last_sync_run() );
		$this->assertSame( 'ok', Memory_Usage::assess( 10 * MB_IN_BYTES, 256 * MB_IN_BYTES )['status'] );
	}
}
