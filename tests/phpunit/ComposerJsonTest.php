<?php

use WP_CLI\Utils;
use WP_CLI\ExitException;
use WP_CLI\Loggers\Execution;
use WP_CLI\Tests\TestCase;

require_once VENDOR_DIR . '/wp-cli/wp-cli/php/utils.php';
require_once VENDOR_DIR . '/wp-cli/wp-cli/php/class-wp-cli.php';
require_once VENDOR_DIR . '/wp-cli/wp-cli/php/class-wp-cli-command.php';

class ComposerJsonTest extends TestCase {

	/**
	 * @var Execution|null
	 */
	private $logger = null;

	/**
	 * @var mixed
	 */
	private $prev_logger = null;

	/**
	 * @var mixed
	 */
	private $prev_capture_exit = null;

	/**
	 * @var string
	 */
	private $temp_dir = '';

	public function set_up() {
		parent::set_up();

		// Save and set logger.
		$class_wp_cli_logger = new \ReflectionProperty( 'WP_CLI', 'logger' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$class_wp_cli_logger->setAccessible( true );
		}
		$this->prev_logger = $class_wp_cli_logger->getValue();

		$this->logger = new Execution();
		WP_CLI::set_logger( $this->logger );

		// Enable exit exception.

		$class_wp_cli_capture_exit = new \ReflectionProperty( 'WP_CLI', 'capture_exit' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$class_wp_cli_capture_exit->setAccessible( true );
		}
		$this->prev_capture_exit = $class_wp_cli_capture_exit->getValue();
		$class_wp_cli_capture_exit->setValue( null, true );

		$temp_dir = Utils\get_temp_dir();
		if ( Utils\is_windows() ) {
			$temp_dir = realpath( $temp_dir ) ?: $temp_dir;
			$temp_dir = str_replace( '\\', '/', $temp_dir );
		}
		$this->temp_dir = rtrim( $temp_dir, '/' ) . '/' . uniqid( 'wp-cli-test-package-composer-json-', true ) . '/';
		mkdir( $this->temp_dir );
	}

	public function tear_down() {
		// Restore logger.
		$class_wp_cli_logger = new \ReflectionProperty( 'WP_CLI', 'logger' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated (Required on PHP < 8.1; deprecated in PHP 8.5.)
			$class_wp_cli_logger->setAccessible( true );
		}
		$class_wp_cli_logger->setValue( null, $this->prev_logger );

		// Restore exit exception.
		$class_wp_cli_capture_exit = new \ReflectionProperty( 'WP_CLI', 'capture_exit' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$class_wp_cli_capture_exit->setAccessible( true );
		}
		$class_wp_cli_capture_exit->setValue( null, $this->prev_capture_exit );

		rmdir( $this->temp_dir );

		parent::tear_down();
	}

	public function test_create_default_composer_json(): void {
		$create_default_composer_json = new \ReflectionMethod( 'Package_Command', 'create_default_composer_json' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$create_default_composer_json->setAccessible( true );
		}

		$package = new Package_Command();

		// Fail with bad directory.
		$exception = null;
		try {
			$create_default_composer_json->invoke( $package, '' );
		} catch ( ExitException $ex ) {
			$exception = $ex;
		}
		$this->assertTrue( null !== $exception );
		$this->assertTrue( 1 === $exception->getCode() );
		$this->assertNotNull( $this->logger );
		$this->assertTrue( empty( $this->logger->stdout ) );
		$this->assertTrue( false !== strpos( $this->logger->stderr, 'Error: Composer directory' ) );

		// Succeed.
		$expected = $this->temp_dir . 'packages/composer.json';
		$actual   = $create_default_composer_json->invoke( $package, $expected );
		$this->assertIsString( $actual );
		$this->assertSame( $this->mac_safe_path( realpath( $expected ) ?: $expected ), $this->mac_safe_path( realpath( $actual ) ?: $actual ) );
		$this->assertTrue( false !== strpos( (string) file_get_contents( $actual ), 'wp-cli/wp-cli' ) );
		if ( ! Utils\is_windows() ) {
			// The invariant that matters is that no other local user can write into the packages
			// directory, whose `vendor/autoload.php` is required on every WP-CLI run. The exact
			// mode depends on the umask, so assert the write bits rather than the literal mode.
			$perms = fileperms( dirname( $actual ) ) & 0777;
			$this->assertSame(
				0,
				$perms & 0022,
				sprintf( 'Packages directory must not be group- or world-writable, got %o.', $perms )
			);
		}
		unlink( $actual );
		rmdir( dirname( $actual ) );
	}

	public function test_get_composer_json_path(): void {
		$env_test                = getenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' );
		$env_home                = getenv( 'HOME' );
		$env_wp_cli_packages_dir = getenv( 'WP_CLI_PACKAGES_DIR' );

		$get_composer_json_path = new \ReflectionMethod( 'Package_Command', 'get_composer_json_path' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$get_composer_json_path->setAccessible( true );
		}

		$package = new Package_Command();

		putenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=1' );
		putenv( 'HOME=' . $this->temp_dir );

		// Create in HOME.
		putenv( 'WP_CLI_PACKAGES_DIR' );
		$expected = $this->temp_dir . '.wp-cli/packages/composer.json';
		$actual   = $get_composer_json_path->invoke( $package );
		$this->assertIsString( $actual );
		$this->assertSame( $this->mac_safe_path( realpath( $expected ) ?: $expected ), $this->mac_safe_path( realpath( $actual ) ?: $actual ) );
		$this->assertTrue( false !== strpos( (string) file_get_contents( $actual ), 'wp-cli/wp-cli' ) );
		unlink( $actual );
		rmdir( dirname( $actual ) );
		rmdir( dirname( dirname( $actual ) ) );

		// Create in WP_CLI_PACKAGES_DIR.
		putenv( 'WP_CLI_PACKAGES_DIR=' . $this->temp_dir . 'packages' );
		$expected = $this->temp_dir . 'packages/composer.json';
		$actual   = $get_composer_json_path->invoke( $package );
		$this->assertIsString( $actual );
		$this->assertSame( $this->mac_safe_path( realpath( $expected ) ?: $expected ), $this->mac_safe_path( realpath( $actual ) ?: $actual ) );
		$this->assertTrue( false !== strpos( (string) file_get_contents( $actual ), 'wp-cli/wp-cli' ) );
		unlink( $actual );
		rmdir( dirname( $actual ) );

		// Do nothing as already exists.
		putenv( 'WP_CLI_PACKAGES_DIR=' . $this->temp_dir . 'packages' );
		$expected = $this->temp_dir . 'packages/composer.json';
		mkdir( $this->temp_dir . 'packages' );
		touch( $expected );
		$actual = $get_composer_json_path->invoke( $package );
		$this->assertIsString( $actual );
		$this->assertSame( $this->mac_safe_path( realpath( $expected ) ?: $expected ), $this->mac_safe_path( realpath( $actual ) ?: $actual ) );
		$this->assertSame( 0, filesize( $actual ) );
		unlink( $actual );
		rmdir( dirname( $actual ) );

		putenv( false === $env_test ? 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' : "WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=$env_test" );
		putenv( false === $env_home ? 'HOME' : "HOME=$env_home" );
		putenv( false === $env_wp_cli_packages_dir ? 'WP_CLI_PACKAGES_DIR' : "WP_CLI_PACKAGES_DIR=$env_wp_cli_packages_dir" );
	}

	public function test_get_composer_json_path_backup_decoded(): void {
		$env_test                = getenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' );
		$env_wp_cli_packages_dir = getenv( 'WP_CLI_PACKAGES_DIR' );

		putenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=1' );
		putenv( 'WP_CLI_PACKAGES_DIR=' . $this->temp_dir . 'packages' );

		$get_composer_json_path_backup_decoded = new \ReflectionMethod( 'Package_Command', 'get_composer_json_path_backup_decoded' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$get_composer_json_path_backup_decoded->setAccessible( true );
		}

		$package = new Package_Command();

		// Fail with bad json.
		$expected = $this->temp_dir . 'packages/composer.json';
		mkdir( $this->temp_dir . 'packages' );
		file_put_contents( $expected, '{' );
		$exception = null;
		try {
			$get_composer_json_path_backup_decoded->invoke( $package );
		} catch ( ExitException $ex ) {
			$exception = $ex;
		}
		$this->assertTrue( null !== $exception );
		$this->assertTrue( 1 === $exception->getCode() );
		$this->assertNotNull( $this->logger );
		$this->assertTrue( empty( $this->logger->stdout ) );
		$this->assertTrue( false !== strpos( $this->logger->stderr, 'Error: Failed to parse' ) );
		unlink( $expected );
		rmdir( dirname( $expected ) );

		// Succeed with newly created.
		$expected = $this->temp_dir . 'packages/composer.json';
		$result   = $get_composer_json_path_backup_decoded->invoke( $package );
		$this->assertIsArray( $result );
		list( $actual, $content, $decoded ) = $result;
		$this->assertIsString( $actual );
		$this->assertSame( $this->mac_safe_path( realpath( $expected ) ?: $expected ), $this->mac_safe_path( realpath( $actual ) ?: $actual ) );
		$this->assertTrue( false !== strpos( (string) file_get_contents( $actual ), 'wp-cli/wp-cli' ) );
		$this->assertSame( file_get_contents( $actual ), $content );
		$this->assertFalse( empty( $decoded ) );
		unlink( $expected );
		rmdir( dirname( $expected ) );

		// Succeed with blank.
		$expected = $this->temp_dir . 'packages/composer.json';
		mkdir( $this->temp_dir . 'packages' );
		file_put_contents( $expected, '{}' );
		$result = $get_composer_json_path_backup_decoded->invoke( $package );
		$this->assertIsArray( $result );
		list( $actual, $content, $decoded ) = $result;
		$this->assertIsString( $actual );
		$this->assertSame( $this->mac_safe_path( realpath( $expected ) ?: $expected ), $this->mac_safe_path( realpath( $actual ) ?: $actual ) );
		$this->assertSame( '{}', $content );
		$this->assertTrue( empty( $decoded ) );
		unlink( $expected );
		rmdir( dirname( $expected ) );

		putenv( false === $env_test ? 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' : "WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=$env_test" );
		putenv( false === $env_wp_cli_packages_dir ? 'WP_CLI_PACKAGES_DIR' : "WP_CLI_PACKAGES_DIR=$env_wp_cli_packages_dir" );
	}

	public function test_installed_packages_filters_dependencies_and_accepts_legacy_names(): void {
		$env_test = getenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' );
		$env_dir  = getenv( 'WP_CLI_PACKAGES_DIR' );
		putenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=1' );
		putenv( 'WP_CLI_PACKAGES_DIR=' . $this->temp_dir );
		mkdir( $this->temp_dir . 'vendor/composer', 0755, true );
		file_put_contents( $this->temp_dir . 'composer.json', '{"require":{"Vendor/Command":"*"}}' );
		file_put_contents( $this->temp_dir . 'vendor/composer/installed.json', '{"packages":[{"name":"vendor/command","version":"1.0.0"},{"name":"vendor/dependency","version":"2.0.0"}]}' );
		$method = new ReflectionMethod( 'Package_Command', 'get_installed_packages' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$method->setAccessible( true );
		}
		try {
			$packages = $method->invoke( new Package_Command() );
			$this->assertIsArray( $packages );
			$this->assertSame( [ 'vendor/command' ], array_column( $packages, 'name' ) );
		} finally {
			unlink( $this->temp_dir . 'composer.json' );
			unlink( $this->temp_dir . 'vendor/composer/installed.json' );
			rmdir( $this->temp_dir . 'vendor/composer' );
			rmdir( $this->temp_dir . 'vendor' );
			putenv( false === $env_test ? 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' : 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=' . $env_test );
			putenv( false === $env_dir ? 'WP_CLI_PACKAGES_DIR' : 'WP_CLI_PACKAGES_DIR=' . $env_dir );
		}
	}

	public function test_sync_root_metadata_updates_version_and_excludes_required_from_replace(): void {
		$method = new \ReflectionMethod( 'Package_Command', 'sync_root_metadata' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated
			$method->setAccessible( true );
		}

		$manipulator = new \WP_CLI\JsonManipulator(
			"{\n    \"name\": \"wp-cli/wp-cli\",\n    \"version\": \"2.12.0\",\n    \"require\": {\n        \"WP-CLI/Export-Command\": \"dev-main\"\n    }\n}\n"
		);

		$method->invoke(
			new Package_Command(),
			$manipulator,
			[ 'WP-CLI/Export-Command' ],
			[
				'wp-cli/entity-command' => '3.0.6',
				'wp-cli/export-command' => '3.0.3',
			]
		);

		$decoded = json_decode( $manipulator->getContents(), true );
		$this->assertIsArray( $decoded );
		$this->assertSame( 'wp-cli/wp-cli', $decoded['name'] );
		$this->assertNotSame( '2.12.0', $decoded['version'] );
		$this->assertSame( [ 'wp-cli/entity-command' => '3.0.6' ], $decoded['replace'] );

		// When no bundled packages remain after excluding required ones, `replace` is removed.
		$method->invoke(
			new Package_Command(),
			$manipulator,
			[ 'wp-cli/export-command' ],
			[ 'wp-cli/export-command' => '3.0.3' ]
		);

		$decoded = json_decode( $manipulator->getContents(), true );
		$this->assertIsArray( $decoded );
		$this->assertArrayNotHasKey( 'replace', $decoded );
	}

	public function test_check_git_package_name_errors_when_gitlab_path_cannot_be_parsed(): void {
		$method = new \ReflectionMethod( 'Package_Command', 'check_git_package_name' );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated (Required on PHP < 8.1; deprecated in PHP 8.5.)
			$method->setAccessible( true );
		}

		$package = new Package_Command();
		$this->assertNotNull( $this->logger );

		foreach ( [ 'https://gitlab.com/org/sub/repo', 'https://gitlab.com/.git' ] as $url ) {
			$this->logger->stdout = '';
			$this->logger->stderr = '';
			$exception            = null;
			try {
				$method->invoke( $package, 'sub/repo', $url, 'dev-main', false );
			} catch ( ExitException $ex ) {
				$exception = $ex;
			}

			$this->assertNotNull( $exception, $url );
			$this->assertSame( 1, $exception->getCode(), $url );
			$this->assertSame( '', $this->logger->stdout, $url );
			$this->assertStringContainsString( "Error: Couldn't parse package name from expected path '<name>/<package>'.", $this->logger->stderr, $url );
		}
	}

	private function mac_safe_path( string $path ): string {
		$path = \WP_CLI\Path::normalize( $path );
		return (string) preg_replace( '#^/private/(var|tmp)/#i', '/$1/', $path );
	}
}
