<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Loggers\Execution;
use WP_CLI\Tests\TestCase;
use WpOrg\Requests\Transport;

require_once VENDOR_DIR . '/wp-cli/wp-cli/php/utils.php';
require_once VENDOR_DIR . '/wp-cli/wp-cli/php/class-wp-cli.php';
require_once VENDOR_DIR . '/wp-cli/wp-cli/php/class-wp-cli-command.php';

class PackageGitInstallUninstallTest extends TestCase {

	/**
	 * @var array<string, mixed>
	 */
	private $saved_wp_cli_state = [];

	/**
	 * @var array<string, string|false>
	 */
	private $saved_env = [];

	/**
	 * @var Execution|null
	 */
	private $logger = null;

	/**
	 * @var string
	 */
	private $temp_dir = '';

	/**
	 * @var string
	 */
	private $packages_dir = '';

	/**
	 * @var array<string, array{status: int, body: string, content_type: string}>
	 */
	private $http_responses = [];

	/**
	 * @var list<string>
	 */
	private $requested_urls = [];

	public function set_up() {
		parent::set_up();

		$this->saved_wp_cli_state = [];
		$reflection               = new ReflectionClass( 'WP_CLI' );
		foreach ( [ 'logger', 'capture_exit', 'hooks', 'hooks_passed', 'hook_bundled' ] as $name ) {
			if ( ! $reflection->hasProperty( $name ) ) {
				continue;
			}
			$property = $this->get_accessible_property( $reflection, $name );

			$this->saved_wp_cli_state[ $name ] = $property->getValue();
			if ( 'capture_exit' === $name ) {
				$property->setValue( null, true );
			} elseif ( 'logger' !== $name ) {
				$property->setValue( null, [] );
			}
		}

		// Avoid reading uninitialized Runner::$config['debug'] when WP_CLI::do_hook() logs debug output.
		$this->logger = new class() extends Execution {
			/**
			 * @param string      $message Message to write.
			 * @param string|bool $group   Debug group.
			 * @return void
			 */
			public function debug( $message, $group = false ) {}
		};
		WP_CLI::set_logger( $this->logger );

		$env_names = [
			'COMPOSER_AUTH',
			'GITHUB_TOKEN',
			'GITLAB_OAUTH_TOKEN',
			'GITLAB_TOKEN',
			'BITBUCKET_CONSUMER_KEY',
			'BITBUCKET_CONSUMER_SECRET',
			'HTTP_BASIC_AUTH',
			'WP_CLI_COMPOSER_BINARY',
			'WP_CLI_PHP_ARGS',
			'WP_CLI_PACKAGES_DIR',
			'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH',
		];

		$this->saved_env = [];
		foreach ( $env_names as $env_name ) {
			$this->saved_env[ $env_name ] = getenv( $env_name );
			putenv( $env_name );
		}

		$this->temp_dir     = sys_get_temp_dir() . '/' . uniqid( 'wp-cli-test-package-git-', true );
		$this->packages_dir = $this->temp_dir . '/packages';
		mkdir( $this->packages_dir, 0755, true );

		$composer_phar = $this->temp_dir . '/composer.phar';
		file_put_contents( $composer_phar, '<?php exit(0);' );

		putenv( 'WP_CLI_COMPOSER_BINARY=' . $composer_phar );
		putenv( 'WP_CLI_PACKAGES_DIR=' . $this->packages_dir );
		putenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH=1' );

		$this->requested_urls = [];
		$this->http_responses = [];
		$this->mock_http( 'https://wp-cli.org/package-index/packages.json', 200, '{"packages":{}}' );

		WP_CLI::add_hook(
			'http_request_options',
			/**
			 * @param array<string, mixed> $options Request options.
			 * @return array<string, mixed>
			 */
			function ( array $options ): array {
				$options['transport'] = $this->create_mock_transport();
				return $options;
			}
		);
	}

	public function tear_down() {
		$reflection = new ReflectionClass( 'WP_CLI' );
		foreach ( $this->saved_wp_cli_state as $name => $value ) {
			$this->get_accessible_property( $reflection, $name )->setValue( null, $value );
		}

		foreach ( $this->saved_env as $name => $value ) {
			putenv( false === $value ? $name : $name . '=' . $value );
		}

		$composer_json = $this->packages_dir . '/composer.json';
		if ( is_file( $composer_json ) ) {
			unlink( $composer_json );
		}
		if ( is_dir( $this->packages_dir ) ) {
			rmdir( $this->packages_dir );
		}
		$composer_phar = $this->temp_dir . '/composer.phar';
		if ( is_file( $composer_phar ) ) {
			unlink( $composer_phar );
		}
		if ( is_dir( $this->temp_dir ) ) {
			rmdir( $this->temp_dir );
		}

		parent::tear_down();
	}

	/**
	 * @dataProvider data_install_git_url_with_version
	 */
	#[DataProvider( 'data_install_git_url_with_version' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function test_install_parses_git_url_and_version(
		string $input,
		string $expected_raw_url,
		string $expected_package,
		string $expected_version,
		string $expected_vcs_url
	): void {
		$this->write_packages_composer_json( [] );
		$this->mock_http( $expected_raw_url, 200, (string) json_encode( [ 'name' => $expected_package ] ) );

		( new Package_Command() )->install( [ $input ], [] );

		$this->assertSame( [ $expected_raw_url ], $this->requested_urls );

		$decoded = $this->read_packages_composer_json();
		$this->assertIsArray( $decoded['require'] );
		$this->assertSame( $expected_version, $decoded['require'][ $expected_package ] );
		$this->assertIsArray( $decoded['repositories'] );
		$this->assertSame(
			[
				'type' => 'vcs',
				'url'  => $expected_vcs_url,
			],
			$decoded['repositories'][ $expected_package ]
		);
	}

	/**
	 * @return array<string, array{string, string, string, string, string}>
	 */
	public static function data_install_git_url_with_version(): array {
		return [
			'github https uppercase .GIT with branch'     => [
				'https://github.com/vendor/repo.GIT:dev-main',
				'https://raw.githubusercontent.com/vendor/repo/main/composer.json',
				'vendor/repo',
				'dev-main',
				'https://github.com/vendor/repo.GIT',
			],
			'github https mixed-case .Git with tag'       => [
				'https://github.com/vendor/repo.Git:v1.2.3',
				'https://raw.githubusercontent.com/vendor/repo/v1.2.3/composer.json',
				'vendor/repo',
				'v1.2.3',
				'https://github.com/vendor/repo.Git',
			],
			'github https uppercase .GIT with commit'     => [
				'https://github.com/vendor/repo.GIT:dev-main#abc1234',
				'https://raw.githubusercontent.com/vendor/repo/abc1234/composer.json',
				'vendor/repo',
				'dev-main#abc1234',
				'https://github.com/vendor/repo.GIT',
			],
			'github ssh uppercase .GIT with branch'       => [
				'git@github.com:vendor/repo.GIT:dev-main',
				'https://raw.githubusercontent.com/vendor/repo/main/composer.json',
				'vendor/repo',
				'dev-main',
				'git@github.com:vendor/repo.GIT',
			],
			'github repo containing .git'                 => [
				'https://github.com/vendor/my.git-repo.git:dev-main',
				'https://raw.githubusercontent.com/vendor/my.git-repo/main/composer.json',
				'vendor/my.git-repo',
				'dev-main',
				'https://github.com/vendor/my.git-repo.git',
			],
			'github repo containing .git and .GIT suffix' => [
				'https://github.com/vendor/my.git-repo.GIT:dev-main',
				'https://raw.githubusercontent.com/vendor/my.git-repo/main/composer.json',
				'vendor/my.git-repo',
				'dev-main',
				'https://github.com/vendor/my.git-repo.GIT',
			],
			'github owner containing .git'                => [
				'https://github.com/my.git-org/repo.git:dev-main',
				'https://raw.githubusercontent.com/my.git-org/repo/main/composer.json',
				'my.git-org/repo',
				'dev-main',
				'https://github.com/my.git-org/repo.git',
			],
		];
	}

	public function test_install_parses_uppercase_git_suffix_without_version(): void {
		$url     = 'https://github.com/vendor/repo.GIT';
		$raw_url = 'https://raw.githubusercontent.com/vendor/repo/main/composer.json';

		$this->write_packages_composer_json( [] );
		// Accept both the normalized and unstripped default-branch API URL until get_github_default_branch() is case-insensitive.
		$this->mock_http( 'https://api.github.com/repos/vendor/repo', 200, '{"default_branch":"main"}' );
		$this->mock_http( 'https://api.github.com/repos/' . $url, 200, '{"default_branch":"main"}' );
		$this->mock_http( $raw_url, 200, '{"name":"vendor/repo"}' );

		( new Package_Command() )->install( [ $url ], [] );

		$this->assertContains( $raw_url, $this->requested_urls );

		$decoded = $this->read_packages_composer_json();
		$this->assertIsArray( $decoded['require'] );
		$this->assertSame( 'dev-main', $decoded['require']['vendor/repo'] );
		$this->assertIsArray( $decoded['repositories'] );
		$this->assertSame(
			[
				'type' => 'vcs',
				'url'  => $url,
			],
			$decoded['repositories']['vendor/repo']
		);
	}

	/**
	 * @dataProvider data_uninstall_gitlab_shortened_identifier
	 */
	#[DataProvider( 'data_uninstall_gitlab_shortened_identifier' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function test_uninstall_resolves_gitlab_shortened_identifier(
		string $identifier,
		string $expected_raw_url,
		int $raw_status,
		string $raw_body,
		string $expected_removed
	): void {
		$gitlab_url = "https://gitlab.com/{$identifier}.git";

		$this->write_packages_composer_json(
			[
				$expected_removed => $gitlab_url,
			]
		);
		$this->mock_http( "https://repo.packagist.org/p2/{$identifier}.json", 404, '{}' );
		$this->mock_http( "https://github.com/{$identifier}.git", 404, '' );
		$this->mock_http( $gitlab_url, 200, '' );
		$this->mock_http( $expected_raw_url, $raw_status, $raw_body );

		( new Package_Command() )->uninstall( [ $identifier ], [] );

		$this->assertContains( $expected_raw_url, $this->requested_urls );
		foreach ( $this->requested_urls as $requested_url ) {
			$this->assertStringStartsNotWith( 'https://api.github.com/', $requested_url );
		}

		$decoded = $this->read_packages_composer_json();
		$this->assertIsArray( $decoded['require'] );
		$this->assertArrayNotHasKey( $expected_removed, $decoded['require'] );
		$this->assertIsArray( $decoded['repositories'] );
		$this->assertArrayNotHasKey( $expected_removed, $decoded['repositories'] );

		$this->assertNotNull( $this->logger );
		$this->assertStringContainsString( "Removing require statement for package '{$expected_removed}'", $this->logger->stdout );
		$this->assertStringContainsString( 'Success: Uninstalled package.', $this->logger->stdout );
	}

	/**
	 * @return array<string, array{string, string, int, string, string}>
	 */
	public static function data_uninstall_gitlab_shortened_identifier(): array {
		return [
			'gitlab repo with mismatched composer name'   => [
				'group/repo',
				'https://gitlab.com/group/repo/-/raw/master/composer.json',
				200,
				'{"name":"actual/pkg"}',
				'actual/pkg',
			],
			'gitlab subgroup with mismatched composer name' => [
				'group/sub/repo',
				'https://gitlab.com/group/sub/repo/-/raw/master/composer.json',
				200,
				'{"name":"actual/sub-pkg"}',
				'actual/sub-pkg',
			],
			'gitlab repo containing .git'                 => [
				'group/my.git-repo',
				'https://gitlab.com/group/my.git-repo/-/raw/master/composer.json',
				200,
				'{"name":"actual/git-pkg"}',
				'actual/git-pkg',
			],
			'gitlab repo missing composer.json on master' => [
				'group/repo',
				'https://gitlab.com/group/repo/-/raw/master/composer.json',
				404,
				'Not Found',
				'group/repo',
			],
		];
	}

	public function test_uninstall_resolves_github_shortened_identifier_with_default_branch(): void {
		$identifier = 'GeekPress/wp-rocket-cli';
		$github_url = "https://github.com/{$identifier}.git";
		$api_url    = "https://api.github.com/repos/{$identifier}";
		$raw_url    = "https://raw.githubusercontent.com/{$identifier}/main/composer.json";

		$this->write_packages_composer_json(
			[
				'wp-media/wp-rocket-cli' => $github_url,
			]
		);
		$this->mock_http( "https://repo.packagist.org/p2/{$identifier}.json", 404, '{}' );
		$this->mock_http( $github_url, 200, '' );
		$this->mock_http( $api_url, 200, '{"default_branch":"main"}' );
		$this->mock_http( $raw_url, 200, '{"name":"wp-media/wp-rocket-cli"}' );

		( new Package_Command() )->uninstall( [ $identifier ], [] );

		$this->assertContains( $api_url, $this->requested_urls );
		$this->assertContains( $raw_url, $this->requested_urls );

		$decoded = $this->read_packages_composer_json();
		$this->assertIsArray( $decoded['require'] );
		$this->assertArrayNotHasKey( 'wp-media/wp-rocket-cli', $decoded['require'] );
		$this->assertIsArray( $decoded['repositories'] );
		$this->assertArrayNotHasKey( 'wp-media/wp-rocket-cli', $decoded['repositories'] );
	}

	public function test_uninstall_packagist_identifier_skips_github_default_branch(): void {
		$identifier = 'vendor/pkg';

		$this->write_packages_composer_json(
			[
				$identifier => 'https://example.com/vendor/pkg.git',
			]
		);
		$this->mock_http( "https://repo.packagist.org/p2/{$identifier}.json", 200, '{"packages":{}}' );

		( new Package_Command() )->uninstall( [ $identifier ], [] );

		foreach ( $this->requested_urls as $requested_url ) {
			$this->assertStringStartsNotWith( 'https://api.github.com/', $requested_url );
		}

		$decoded = $this->read_packages_composer_json();
		$this->assertIsArray( $decoded['require'] );
		$this->assertArrayNotHasKey( $identifier, $decoded['require'] );
	}

	private function mock_http( string $url, int $status, string $body, string $content_type = 'application/json' ): void {
		$this->http_responses[ $url ] = [
			'status'       => $status,
			'body'         => $body,
			'content_type' => $content_type,
		];
	}

	private function create_mock_transport(): Transport {
		$handler = function ( string $url ): string {
			$this->requested_urls[] = $url;
			if ( ! isset( $this->http_responses[ $url ] ) ) {
				throw new RuntimeException( "Unexpected HTTP request: {$url}" );
			}
			$response = $this->http_responses[ $url ];
			return "HTTP/1.1 {$response['status']} Status\r\nContent-Type: {$response['content_type']}\r\n\r\n{$response['body']}";
		};

		return new class( $handler ) implements Transport {
			/**
			 * @var callable(string): string
			 */
			private $handler;

			/**
			 * @param callable(string): string $handler Request handler.
			 */
			public function __construct( callable $handler ) {
				$this->handler = $handler;
			}

			/**
			 * @param string              $url     URL to request.
			 * @param array<mixed>        $headers Request headers.
			 * @param string|array<mixed> $data    Request data.
			 * @param array<mixed>        $options Request options.
			 * @return string
			 */
			public function request( $url, $headers = [], $data = [], $options = [] ) {
				$handler = $this->handler;
				return $handler( $url );
			}

			/**
			 * @param array<mixed> $requests Requests to send.
			 * @param array<mixed> $options  Global options.
			 * @return array<mixed>
			 */
			public function request_multiple( $requests, $options ) {
				throw new RuntimeException( 'Parallel requests are not supported.' );
			}

			/**
			 * @param array<string, bool> $capabilities Capabilities to test.
			 * @return bool
			 */
			public static function test( $capabilities = [] ) {
				return true;
			}
		};
	}

	/**
	 * @param array<string, string> $packages Map of package name to VCS URL.
	 */
	private function write_packages_composer_json( array $packages ): void {
		$require      = [];
		$repositories = [
			'wp-cli' => [
				'type'      => 'composer',
				'url'       => 'https://wp-cli.org/package-index/',
				'canonical' => false,
			],
		];
		foreach ( $packages as $name => $url ) {
			$require[ $name ]      = 'dev-master';
			$repositories[ $name ] = [
				'type' => 'vcs',
				'url'  => $url,
			];
		}

		$data = [
			'name'         => 'wp-cli/wp-cli',
			'require'      => (object) $require,
			'repositories' => $repositories,
		];
		file_put_contents(
			$this->packages_dir . '/composer.json',
			(string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n"
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function read_packages_composer_json(): array {
		$contents = file_get_contents( $this->packages_dir . '/composer.json' );
		$this->assertIsString( $contents );
		$decoded = json_decode( $contents, true );
		$this->assertIsArray( $decoded );
		/** @var array<string, mixed> $decoded */
		return $decoded;
	}

	/**
	 * @param ReflectionClass<WP_CLI> $reflection Reflection instance for WP_CLI.
	 * @param string                  $name       Property name.
	 */
	private function get_accessible_property( ReflectionClass $reflection, string $name ): ReflectionProperty {
		$property = $reflection->getProperty( $name );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated (Required on PHP < 8.1; deprecated in PHP 8.5.)
			$property->setAccessible( true );
		}

		return $property;
	}
}
