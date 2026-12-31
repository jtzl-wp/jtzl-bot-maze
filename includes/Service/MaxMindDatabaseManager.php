<?php
/**
 * MaxMind Database Manager
 *
 * Handles downloading and updating the GeoLite2-Country database.
 *
 * @package JTZL\Bot_Maze
 * @since 1.0.0
 */

namespace JTZL\Bot_Maze\Service;

// @codeCoverageIgnoreStart
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// @codeCoverageIgnoreEnd

/**
 * MaxMind Database Manager
 *
 * Downloads, extracts, and updates the GeoLite2-Country MMDB file
 * from MaxMind's download service using a user-provided license key.
 *
 * @since 1.0.0
 */
class MaxMindDatabaseManager {

	/**
	 * MaxMind download URL template.
	 *
	 * @var string
	 */
	private const DOWNLOAD_URL = 'https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-Country&license_key=%s&suffix=tar.gz';

	/**
	 * Download timeout in seconds.
	 *
	 * @var int
	 */
	private const DOWNLOAD_TIMEOUT = 30;

	/**
	 * The database filename inside the archive.
	 *
	 * @var string
	 */
	private const DB_FILENAME = 'GeoLite2-Country.mmdb';

	/**
	 * Get the storage directory for the database.
	 *
	 * @return string Absolute path to the storage directory (with trailing slash).
	 * @since 1.0.0
	 */
	public static function get_storage_dir(): string {
		return WP_CONTENT_DIR . '/jtzl-bot-maze/geolite2/';
	}

	/**
	 * Get the expected database file path.
	 *
	 * @return string Absolute path to the .mmdb file.
	 * @since 1.0.0
	 */
	public static function get_database_path(): string {
		return self::get_storage_dir() . self::DB_FILENAME;
	}

	/**
	 * Download and install the GeoLite2-Country database.
	 *
	 * @param string $license_key MaxMind license key.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 * @since 1.0.0
	 */
	public function download_database( string $license_key ) {
		if ( '' === $license_key ) {
			return new \WP_Error( 'jtzl_bm_maxmind_no_key', __( 'MaxMind license key is required.', 'jtzl-bot-maze' ) );
		}

		// WordPress loads wp_tempnam() only in the admin; the weekly cron update runs outside it.
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$url      = sprintf( self::DOWNLOAD_URL, rawurlencode( $license_key ) );
		$tmp_file = wp_tempnam( 'jtzl_bm_maxmind_' );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'  => self::DOWNLOAD_TIMEOUT,
				'stream'   => true,
				'filename' => $tmp_file,
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error( 'jtzl_bm_maxmind_download_failed', $response->get_error_message() );
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error( 'jtzl_bm_maxmind_invalid_key', __( 'Invalid MaxMind license key.', 'jtzl-bot-maze' ) );
		}

		if ( 200 !== $code ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'jtzl_bm_maxmind_http_error',
				/* translators: %d: HTTP response code */
				sprintf( __( 'MaxMind download returned HTTP %d.', 'jtzl-bot-maze' ), $code )
			);
		}

		$result = $this->extract_mmdb( $tmp_file );
		wp_delete_file( $tmp_file );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_option( 'jtzl_bm_maxmind_last_updated', gmdate( 'c' ) );

		return true;
	}

	/**
	 * Extract the .mmdb file from a tar.gz archive.
	 *
	 * @param string $archive_path Path to the downloaded tar.gz file.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 * @since 1.0.0
	 */
	private function extract_mmdb( string $archive_path ) {
		try {
			$phar    = new \PharData( $archive_path );
			$storage = self::get_storage_dir();

			if ( ! file_exists( $storage ) ) {
				wp_mkdir_p( $storage );
			}

			// Protect directory from direct web access.
			$index_path = $storage . 'index.php';
			if ( ! file_exists( $index_path ) ) {
				file_put_contents( $index_path, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}

			$mmdb_path = $this->find_mmdb_in_archive( $phar );
			if ( null === $mmdb_path ) {
				return new \WP_Error( 'jtzl_bm_maxmind_no_mmdb', __( 'No .mmdb file found in the MaxMind archive.', 'jtzl-bot-maze' ) );
			}

			$install_result = $this->install_mmdb( $mmdb_path, $storage );
			if ( is_wp_error( $install_result ) ) { // @codeCoverageIgnoreStart
				return $install_result; // Filesystem write failure.
			} // @codeCoverageIgnoreEnd

			return true;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'jtzl_bm_maxmind_extract_failed', $e->getMessage() );
		}
	}

	/**
	 * Walk a MaxMind tar archive to locate the .mmdb payload.
	 *
	 * MaxMind ships the database inside a versioned subdirectory, so we
	 * look one level deep as well as at the archive root.
	 *
	 * @param \PharData $phar Opened archive.
	 * @return string|null Absolute path to the .mmdb file, or null if not found.
	 * @since 1.0.0
	 */
	private function find_mmdb_in_archive( \PharData $phar ): ?string {
		foreach ( $phar as $file ) {
			if ( self::DB_FILENAME === $file->getFilename() ) {
				return $file->getPathname();
			}

			if ( ! $file->isDir() ) {
				continue;
			}

			$inner_phar = new \PharData( $file->getPathname() );
			foreach ( $inner_phar as $inner_file ) {
				if ( self::DB_FILENAME === $inner_file->getFilename() ) {
					return $inner_file->getPathname();
				}
			}
		}

		return null;
	}

	/**
	 * Install the .mmdb file to the storage directory atomically.
	 *
	 * @param string $source_path  Path to the extracted .mmdb file.
	 * @param string $storage_dir  Target storage directory.
	 * @return void
	 * @since 1.0.0
	 */
	/**
	 * Install the .mmdb file to the storage directory atomically.
	 *
	 * @param string $source_path  Path to the extracted .mmdb file.
	 * @param string $storage_dir  Target storage directory.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 * @since 1.0.0
	 */
	private function install_mmdb( string $source_path, string $storage_dir ) {
		$target  = $storage_dir . self::DB_FILENAME;
		$tmp_dst = $storage_dir . self::DB_FILENAME . '.tmp';

		// @codeCoverageIgnoreStart — Filesystem write failures cannot be reliably triggered in tests.
		if ( ! copy( $source_path, $tmp_dst ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new \WP_Error( 'jtzl_bm_maxmind_copy_failed', __( 'Failed to copy the database file.', 'jtzl-bot-maze' ) );
		}

		if ( ! rename( $tmp_dst, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp_dst );
			return new \WP_Error( 'jtzl_bm_maxmind_rename_failed', __( 'Failed to install the database file.', 'jtzl-bot-maze' ) );
		}
		// @codeCoverageIgnoreEnd

		return true;
	}

	/**
	 * Delete the database and storage directory.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function cleanup(): void {
		$storage_dirs = array(
			self::get_storage_dir(),
			// Legacy storage directory from the prior jtzl-bot-labyrinth slug.
			WP_CONTENT_DIR . '/jtzl-bot-labyrinth/geolite2/',
			// Legacy storage directory from the older jtzl-bot-be-gone slug.
			WP_CONTENT_DIR . '/jtzl-bot-be-gone/geolite2/',
		);

		foreach ( $storage_dirs as $storage ) {
			self::remove_storage_dir( $storage );
		}
	}

	/**
	 * Recursively delete a storage directory and its contents.
	 *
	 * @param string $storage Absolute storage directory path.
	 * @return void
	 * @since 1.0.0
	 */
	private static function remove_storage_dir( string $storage ): void {
		if ( ! is_dir( $storage ) ) {
			return;
		}

		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $storage, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $file ) {
			if ( $file->isDir() ) {
				rmdir( $file->getRealPath() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $file->getRealPath() );
			}
		}

		rmdir( $storage ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
