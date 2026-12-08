<?php
declare( strict_types=1 );

namespace WP4Odoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PHP memory headroom, for the Health tab and `wp wp4odoo health`.
 *
 * The sync engine stops a batch when memory usage nears the PHP limit
 * (Sync_Engine::MEMORY_THRESHOLD), and skips the whole run when the limit is
 * already nearly reached before the first job — on a site whose plugins use
 * most of a low limit, synchronization then stalls without any error. Each
 * sync run records its peak usage so the Health report can say so.
 *
 * @package WP4Odoo
 * @since   3.11.0
 */
final class Memory_Usage {

	/**
	 * Option holding the last sync run's memory figures.
	 */
	public const OPTION = 'wp4odoo_sync_memory';

	/**
	 * Share of the limit above which the headroom is reported as low.
	 *
	 * Below the engine's default stop threshold (0.8), so the warning comes first.
	 */
	public const WARNING_RATIO = 0.7;

	/**
	 * Current PHP memory limit in bytes, or -1 when unlimited.
	 *
	 * @return int
	 */
	public static function limit_bytes(): int {
		$limit = trim( (string) ini_get( 'memory_limit' ) );
		if ( '' === $limit || '-1' === $limit ) {
			return -1;
		}
		return (int) wp_convert_hr_to_bytes( $limit );
	}

	/**
	 * Record the memory figures of the sync run that just ended.
	 *
	 * Values are rounded to whole megabytes, so consecutive similar runs leave
	 * the option unchanged and update_option() writes nothing.
	 *
	 * @param bool $skipped Whether the run was skipped because memory was already near the limit.
	 * @return void
	 */
	public static function record_sync_run( bool $skipped ): void {
		update_option(
			self::OPTION,
			[
				'peak_mb'  => self::to_mb( memory_get_peak_usage( true ) ),
				'limit_mb' => self::to_mb( self::limit_bytes() ),
				'skipped'  => $skipped,
			],
			false
		);
	}

	/**
	 * Last sync run's figures, or null when no run was recorded yet.
	 *
	 * @return array{peak_mb: int, limit_mb: int, skipped: bool}|null
	 */
	public static function last_sync_run(): ?array {
		$run = get_option( self::OPTION, null );
		if ( ! is_array( $run ) || ! isset( $run['peak_mb'], $run['limit_mb'] ) ) {
			return null;
		}
		return [
			'peak_mb'  => (int) $run['peak_mb'],
			'limit_mb' => (int) $run['limit_mb'],
			'skipped'  => ! empty( $run['skipped'] ),
		];
	}

	/**
	 * Health assessment: status (ok, warning or error) and a one-line explanation.
	 *
	 * Error when the last sync run was skipped for lack of memory; warning when
	 * this request or the last sync run used WARNING_RATIO of the limit or more.
	 *
	 * @param int|null $peak_bytes  Peak usage of the current request (null: measure it).
	 * @param int|null $limit_bytes Memory limit of the current request (null: read it).
	 * @return array{status: string, detail: string}
	 */
	public static function assess( ?int $peak_bytes = null, ?int $limit_bytes = null ): array {
		$peak_mb  = self::to_mb( $peak_bytes ?? memory_get_peak_usage( true ) );
		$limit_mb = self::to_mb( $limit_bytes ?? self::limit_bytes() );
		$run      = self::last_sync_run();

		$parts = [
			sprintf(
				/* translators: 1: memory used in MB, 2: memory limit (e.g. "256 MB" or "unlimited") */
				__( 'This request: %1$d MB of %2$s.', 'wp4odoo' ),
				$peak_mb,
				self::format_limit( $limit_mb )
			),
		];
		if ( null !== $run ) {
			$parts[] = sprintf(
				/* translators: 1: memory used in MB, 2: memory limit (e.g. "256 MB" or "unlimited") */
				__( 'Last sync run: %1$d MB of %2$s.', 'wp4odoo' ),
				$run['peak_mb'],
				self::format_limit( $run['limit_mb'] )
			);
		}

		if ( null !== $run && $run['skipped'] ) {
			$parts[] = __( 'The last sync run was skipped: memory was already near the PHP limit before the first job. Raise the limit (WP_MEMORY_LIMIT in wp-config.php).', 'wp4odoo' );
			return [
				'status' => 'error',
				'detail' => implode( ' ', $parts ),
			];
		}

		$low = self::is_low( $peak_mb, $limit_mb ) || ( null !== $run && self::is_low( $run['peak_mb'], $run['limit_mb'] ) );
		if ( $low ) {
			$parts[] = __( 'Little headroom: synchronization stops a batch when memory nears the limit. Consider raising it (WP_MEMORY_LIMIT in wp-config.php).', 'wp4odoo' );
		}

		return [
			'status' => $low ? 'warning' : 'ok',
			'detail' => implode( ' ', $parts ),
		];
	}

	/**
	 * Whether a usage leaves too little headroom under a limit.
	 *
	 * @param int $used_mb  Usage in MB.
	 * @param int $limit_mb Limit in MB (-1 = unlimited).
	 * @return bool
	 */
	private static function is_low( int $used_mb, int $limit_mb ): bool {
		return $limit_mb > 0 && $used_mb >= $limit_mb * self::WARNING_RATIO;
	}

	/**
	 * Bytes to whole megabytes, keeping -1 (unlimited) as is.
	 *
	 * @param int $bytes Bytes, or -1.
	 * @return int
	 */
	private static function to_mb( int $bytes ): int {
		return $bytes < 0 ? -1 : (int) round( $bytes / MB_IN_BYTES );
	}

	/**
	 * Human-readable limit.
	 *
	 * @param int $limit_mb Limit in MB (-1 = unlimited).
	 * @return string
	 */
	private static function format_limit( int $limit_mb ): string {
		if ( $limit_mb < 0 ) {
			return __( 'unlimited', 'wp4odoo' );
		}
		/* translators: %d: memory limit in MB */
		return sprintf( __( '%d MB', 'wp4odoo' ), $limit_mb );
	}
}
