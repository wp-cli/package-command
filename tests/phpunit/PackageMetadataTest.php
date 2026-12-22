<?php

use WP_CLI\Package\InstalledPackages;
use WP_CLI\Package\PackageIndex;
use WP_CLI\Tests\TestCase;

class PackageMetadataTest extends TestCase {

	public function test_package_index(): void {
		$fixture = file_get_contents( __DIR__ . '/fixtures/package-index.json' );
		$this->assertIsString( $fixture );
		$data = json_decode( $fixture, true );
		$this->assertIsArray( $data );
		$packages = PackageIndex::parse( $data );
		$this->assertSame( [ 'Vendor/Command', 'vendor/other' ], array_keys( $packages ) );
		$this->assertSame( [ 'v1.0.0', 'dev-main' ], $packages['Vendor/Command']['versions'] );
		$this->assertSame( 'First Author, Second Author', $packages['Vendor/Command']['authors'] );
		$this->assertSame( 'A command', $packages['Vendor/Command']['description'] );
		$this->assertSame( '', $packages['vendor/other']['authors'] );
		$this->assertSame( [], PackageIndex::parse( [ 'includes' => [ 'include.json' => [] ] ] ) );
	}

	public function test_installed_json_shapes(): void {
		$path    = tempnam( sys_get_temp_dir(), 'installed-' );
		$package = [
			'name'    => 'vendor/command',
			'version' => 'dev-main',
			'source'  => [ 'reference' => 'abcdef123456789' ],
			'authors' => [ [ 'name' => 'Author' ] ],
		];
		try {
			file_put_contents( $path, json_encode( [ $package ] ) );
			$composer_one = InstalledPackages::read( $path );
			file_put_contents(
				$path,
				json_encode(
					[
						'packages' => [ $package ],
						'dev'      => true,
					]
				)
			);
			$this->assertSame( $composer_one, InstalledPackages::read( $path ) );
			$this->assertSame( 'dev-main abcdef123456789', $composer_one['vendor/command']['full_version'] );
			$this->assertSame( 'Author', $composer_one['vendor/command']['authors'] );
			$package['version'] = 'v1.0.0';
			file_put_contents( $path, json_encode( [ $package ] ) );
			$this->assertSame( 'v1.0.0', InstalledPackages::read( $path )['vendor/command']['full_version'] );
		} finally {
			unlink( $path );
		}
		$this->assertSame( [], InstalledPackages::read( $path ) );
	}

	public function test_package_names(): void {
		foreach ( [ 'vendor/package', 'Vendor/Package', 'vendor/foo--bar', 'vendor/foo_bar.baz' ] as $name ) {
			$this->assertNull( InstalledPackages::has_naming_error( $name ), $name );
		}
		foreach ( [ '..', '../outside', 'vendor/../outside', '/absolute', 'vendor/foo---bar', "vendor/package\n" ] as $name ) {
			$this->assertNotNull( InstalledPackages::has_naming_error( $name ), $name );
		}
	}

	public function test_outdated_mapping(): void {
		$package = [
			'name'    => 'Vendor/Command',
			'version' => 'v1.0.0',
		];
		$updates = [
			'installed' => [
				[
					'name'   => 'vendor/other',
					'latest' => 'v5.0.0',
				],
				[
					'name'   => 'vendor/command',
					'latest' => 'v2.0.0',
				],
			],
		];
		$updated = InstalledPackages::with_update( $package, $updates );
		$this->assertSame( 'available', $updated['update'] );
		$this->assertSame( 'v2.0.0', $updated['update_version'] );
		$package['version'] = 'v2.0.0';
		$this->assertSame( 'none', InstalledPackages::with_update( $package, $updates )['update'] );
		$this->assertSame( '', InstalledPackages::with_update( $package, [] )['update_version'] );
		$this->assertSame( 'error', InstalledPackages::with_update( $package, null )['update'] );
		$this->assertSame( 'error', InstalledPackages::with_update( $package, null )['update_version'] );

		$dev     = [
			'name'    => 'vendor/branch',
			'version' => 'dev-main',
		];
		$updates = [
			'installed' => [
				[
					'name'          => 'vendor/branch',
					'latest'        => 'dev-main 180a970',
					'latest-status' => 'semver-safe-update',
				],
			],
		];
		$updated = InstalledPackages::with_update( $dev, $updates );
		$this->assertSame( 'available', $updated['update'] );
		$this->assertSame( 'dev-main', $updated['update_version'] );
		$updates['installed'][0]['latest-status'] = 'up-to-date';
		$this->assertSame( 'none', InstalledPackages::with_update( $dev, $updates )['update'] );
	}

	public function test_bundled_packages_reads_installed_php(): void {
		$tmp_dir = sys_get_temp_dir() . '/wp-cli-bundled-' . bin2hex( random_bytes( 4 ) );
		mkdir( $tmp_dir . '/composer', 0755, true );
		mkdir( $tmp_dir . '/wp-cli/entity-command', 0755, true );
		mkdir( $tmp_dir . '/wp-cli/package-command', 0755, true );
		mkdir( $tmp_dir . '/wp-cli/unaliased-command', 0755, true );
		mkdir( $tmp_dir . '/wp-cli/wp-cli', 0755, true );

		$installed = [
			'versions' => [
				'wp-cli/entity-command'    => [
					'pretty_version' => 'v3.0.6',
					'version'        => '3.0.6.0',
					'type'           => 'wp-cli-package',
					'install_path'   => $tmp_dir . '/wp-cli/entity-command',
					'aliases'        => [],
				],
				'wp-cli/package-command'   => [
					'pretty_version' => 'dev-main',
					'version'        => 'dev-main',
					'type'           => 'wp-cli-package',
					'install_path'   => $tmp_dir . '/wp-cli/package-command',
					'aliases'        => [ '3.x-dev' ],
				],
				'wp-cli/unaliased-command' => [
					'pretty_version' => 'dev-main',
					'version'        => 'dev-main',
					'type'           => 'wp-cli-package',
					'install_path'   => $tmp_dir . '/wp-cli/unaliased-command',
					'aliases'        => [],
				],
				'wp-cli/missing-command'   => [
					'pretty_version' => 'v3.0.0',
					'version'        => '3.0.0.0',
					'type'           => 'wp-cli-package',
					'install_path'   => $tmp_dir . '/wp-cli/does-not-exist',
					'aliases'        => [],
				],
				'wp-cli/wp-cli'            => [
					'pretty_version' => 'v3.0.0',
					'version'        => '3.0.0.0',
					'type'           => 'library',
					'install_path'   => $tmp_dir . '/wp-cli/wp-cli',
					'aliases'        => [],
				],
			],
		];

		file_put_contents(
			$tmp_dir . '/composer/installed.php',
			'<?php return ' . var_export( $installed, true ) . ";\n"
		);

		try {
			$this->assertSame(
				[
					'wp-cli/entity-command'  => '3.0.6',
					'wp-cli/package-command' => '3.x-dev',
				],
				InstalledPackages::bundled( $tmp_dir )
			);
			$this->assertSame( [], InstalledPackages::bundled( '' ) );
			$this->assertSame( [], InstalledPackages::bundled( $tmp_dir . '/missing' ) );
		} finally {
			unlink( $tmp_dir . '/composer/installed.php' );
			foreach ( [
				$tmp_dir . '/composer',
				$tmp_dir . '/wp-cli/entity-command',
				$tmp_dir . '/wp-cli/package-command',
				$tmp_dir . '/wp-cli/unaliased-command',
				$tmp_dir . '/wp-cli/wp-cli',
				$tmp_dir . '/wp-cli',
				$tmp_dir,
			] as $dir ) {
				if ( is_dir( $dir ) ) {
					rmdir( $dir );
				}
			}
		}
	}
}
