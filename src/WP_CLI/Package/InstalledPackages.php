<?php

namespace WP_CLI\Package;

use RuntimeException;

/**
 * Reads Composer's installed metadata and update reports.
 */
class InstalledPackages {

	/**
	 * @param string $path Path to Composer's installed.json.
	 * @return array<string, array{name: string, description: string, authors: string, version: string, full_version: string, source_reference: string}>
	 */
	public static function read( $path ) {
		if ( ! is_file( $path ) ) {
			return [];
		}
		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			throw new RuntimeException( "Failed to read {$path}." );
		}
		$data = json_decode( $contents, true );
		if ( ! is_array( $data ) ) {
			throw new RuntimeException( "Parse error in {$path}: " . json_last_error_msg() );
		}
		$entries  = isset( $data['packages'] ) && is_array( $data['packages'] ) ? $data['packages'] : $data;
		$packages = [];
		foreach ( $entries as $package ) {
			if ( ! is_array( $package ) || ! isset( $package['name'], $package['version'] ) || ! is_string( $package['name'] ) || ! is_string( $package['version'] ) ) {
				continue;
			}
			$name              = $package['name'];
			$version           = $package['version'];
			$description       = isset( $package['description'] ) && is_string( $package['description'] ) ? $package['description'] : '';
			$authors           = isset( $package['authors'] ) && is_array( $package['authors'] ) ? $package['authors'] : [];
			$source_reference  = isset( $package['source'] ) && is_array( $package['source'] ) && isset( $package['source']['reference'] ) && is_string( $package['source']['reference'] ) ? $package['source']['reference'] : null;
			$packages[ $name ] = [
				'name'             => $name,
				'description'      => $description,
				'authors'          => implode( ', ', array_column( $authors, 'name' ) ),
				'version'          => $version,
				'full_version'     => $version . ( 0 === strpos( $version, 'dev-' ) && null !== $source_reference ? ' ' . $source_reference : '' ),
				'source_reference' => $source_reference ?? '',
			];
		}
		return $packages;
	}

	/**
	 * Reads bundled WP-CLI command packages from WP-CLI's own vendor/composer/installed.php.
	 *
	 * Reads the file directly instead of calling Composer\InstalledVersions so the
	 * result cannot be polluted by an already-loaded packages autoloader.
	 *
	 * @param string $vendor_dir Path to WP-CLI's vendor directory (WP_CLI_VENDOR_DIR).
	 * @return array<string, string> Map of lowercase package name to Composer version.
	 */
	public static function bundled( $vendor_dir ) {
		if ( '' === $vendor_dir ) {
			return [];
		}

		$installed_php = rtrim( $vendor_dir, '/\\' ) . '/composer/installed.php';
		if ( ! is_readable( $installed_php ) ) {
			return [];
		}

		$data = require $installed_php;
		if ( ! is_array( $data ) || empty( $data['versions'] ) || ! is_array( $data['versions'] ) ) {
			return [];
		}

		$bundled = [];
		foreach ( $data['versions'] as $name => $info ) {
			if ( ! is_string( $name ) || ! is_array( $info ) ) {
				continue;
			}
			if ( 'wp-cli-package' !== ( $info['type'] ?? '' ) ) {
				continue;
			}
			if ( empty( $info['install_path'] ) || ! is_string( $info['install_path'] ) || ! is_dir( $info['install_path'] ) ) {
				continue;
			}

			$version = self::resolve_replace_version( $info );
			if ( null !== $version ) {
				$bundled[ strtolower( $name ) ] = $version;
			}
		}

		ksort( $bundled );

		return $bundled;
	}

	/**
	 * Resolves a Composer-compatible version string for a bundled package's `replace` entry.
	 *
	 * @param array<string, mixed> $info Entry from Composer's installed.php.
	 * @return string|null Version string suitable for `replace`, or null if unversioned.
	 */
	private static function resolve_replace_version( array $info ) {
		$pretty = isset( $info['pretty_version'] ) && is_string( $info['pretty_version'] ) ? $info['pretty_version'] : '';
		if ( '' !== $pretty && preg_match( '/^v?(\d+\.\d+.*)$/i', $pretty, $matches ) ) {
			return $matches[1];
		}

		if ( isset( $info['aliases'] ) && is_array( $info['aliases'] ) ) {
			foreach ( $info['aliases'] as $alias ) {
				if ( is_string( $alias ) && preg_match( '/^\d+\.(?:\d+\.)?x-dev$/', $alias ) ) {
					return $alias;
				}
			}
		}

		$version = isset( $info['version'] ) && is_string( $info['version'] ) ? $info['version'] : '';
		if ( '' !== $version && preg_match( '/^\d+\.\d+\.\d+/', $version ) ) {
			return $version;
		}

		return null;
	}

	/**
	 * @param string $name Package name to validate.
	 * @return string|null Error message if invalid, or null if valid.
	 */
	public static function has_naming_error( $name ) {
		if ( ! preg_match( '{^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$}iD', $name ) ) {
			return 'The package name is invalid, it should have a vendor name, a forward slash, and a package name.';
		}
		return null;
	}

	/**
	 * @param array{name: string, version?: string, ...<string, mixed>} $package  Installed metadata.
	 * @param array<mixed>|null                                         $outdated Composer output, or null if the check failed.
	 * @return array<string, mixed>
	 */
	public static function with_update( array $package, $outdated ) {
		$package['update']         = null === $outdated ? 'error' : 'none';
		$package['update_version'] = null === $outdated ? 'error' : '';
		$installed                 = isset( $outdated['installed'] ) && is_array( $outdated['installed'] ) ? $outdated['installed'] : [];
		foreach ( $installed as $candidate ) {
			if ( ! is_array( $candidate ) || ! isset( $candidate['name'], $candidate['latest'] ) || ! is_string( $candidate['name'] ) ) {
				continue;
			}
			if ( strtolower( $package['name'] ) !== strtolower( $candidate['name'] ) ) {
				continue;
			}
			// Composer appends the source reference to dev versions ("dev-main 180a970"); the column shows the version.
			$latest_raw = is_scalar( $candidate['latest'] ) ? (string) $candidate['latest'] : '';
			$latest     = explode( ' ', trim( $latest_raw ), 2 )[0];
			if ( 'up-to-date' === ( $candidate['latest-status'] ?? '' ) || ( isset( $package['version'] ) && $candidate['latest'] === $package['version'] ) ) {
				break;
			}
			$package['update']         = 'available';
			$package['update_version'] = $latest;
			break;
		}
		return $package;
	}
}
