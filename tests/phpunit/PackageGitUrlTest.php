<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\ExitException;
use WP_CLI\Loggers\Execution;
use WP_CLI\Tests\TestCase;

require_once VENDOR_DIR . '/wp-cli/wp-cli/php/utils.php';
require_once VENDOR_DIR . '/wp-cli/wp-cli/php/class-wp-cli.php';
require_once VENDOR_DIR . '/wp-cli/wp-cli/php/class-wp-cli-command.php';

class PackageGitUrlTest extends TestCase {

	const INTERCEPT_PREFIX = 'Intercepted HTTP request: ';

	/**
	 * @var array<string, mixed>
	 */
	private $saved_wp_cli_state = [];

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
		WP_CLI::set_logger(
			new class() extends Execution {
				/**
				 * @param string      $message Message to write.
				 * @param string|bool $group   Debug group.
				 * @return void
				 */
				public function debug( $message, $group = false ) {}
			}
		);
		WP_CLI::add_hook(
			'http_request_options',
			static function ( $options, $method, string $url ) {
				throw new RuntimeException( self::INTERCEPT_PREFIX . $url );
			}
		);
	}

	public function tear_down() {
		$reflection = new ReflectionClass( 'WP_CLI' );
		foreach ( $this->saved_wp_cli_state as $name => $value ) {
			$this->get_accessible_property( $reflection, $name )->setValue( null, $value );
		}

		parent::tear_down();
	}

	/**
	 * @dataProvider data_check_git_package_name
	 */
	#[DataProvider( 'data_check_git_package_name' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function test_check_git_package_name_request_url( string $package_name, string $url, string $expected_request_url ): void {
		$actual = $this->capture_request_url( 'check_git_package_name', $package_name, $url, 'dev-main', false );
		$this->assertSame( $expected_request_url, $actual );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_check_git_package_name(): array {
		return [
			'gitlab https'                          => [
				'group/repo',
				'https://gitlab.com/group/repo.git',
				'https://gitlab.com/group/repo/-/raw/main/composer.json',
			],
			'gitlab https subgroup'                 => [
				'sub/repo',
				'https://gitlab.com/group/sub/repo.git',
				'https://gitlab.com/group/sub/repo/-/raw/main/composer.json',
			],
			'gitlab https mixed-case host'          => [
				'sub/repo',
				'https://GitLab.com/group/sub/repo.git',
				'https://gitlab.com/group/sub/repo/-/raw/main/composer.json',
			],
			'gitlab https uppercase host'           => [
				'group/repo',
				'https://GITLAB.COM/group/repo.git',
				'https://gitlab.com/group/repo/-/raw/main/composer.json',
			],
			'gitlab https uppercase .GIT'           => [
				'group/repo',
				'https://gitlab.com/group/repo.GIT',
				'https://gitlab.com/group/repo/-/raw/main/composer.json',
			],
			'gitlab https explicit port'            => [
				'sub/Repo',
				'https://GitLab.com:443/group/sub/Repo.git',
				'https://gitlab.com/group/sub/Repo/-/raw/main/composer.json',
			],
			'gitlab https userinfo uppercase host'  => [
				'group/repo',
				'https://GITLAB.COM:secret@gitlab.com/group/repo.git',
				'https://gitlab.com/group/repo/-/raw/main/composer.json',
			],
			'gitlab https userinfo exact host'      => [
				'group/repo',
				'https://gitlab.com:secret@gitlab.com/group/repo.git',
				'https://gitlab.com/group/repo/-/raw/main/composer.json',
			],
			'gitlab https userinfo port mixed case' => [
				'sub/My.Repo',
				'https://oauth2:tok@GitLab.com:443/group/sub/My.Repo.git',
				'https://gitlab.com/group/sub/My.Repo/-/raw/main/composer.json',
			],
			'gitlab ssh'                            => [
				'sub/repo',
				'git@gitlab.com:group/sub/repo.git',
				'https://gitlab.com/group/sub/repo/-/raw/main/composer.json',
			],
			'gitlab ssh mixed-case host'            => [
				'sub/repo',
				'git@GitLab.com:group/sub/repo.git',
				'https://gitlab.com/group/sub/repo/-/raw/main/composer.json',
			],
			'gitlab ssh mixed-case host and repo'   => [
				'sub/Repo',
				'git@GitLab.com:group/sub/Repo.git',
				'https://gitlab.com/group/sub/Repo/-/raw/main/composer.json',
			],
			'gitlab ssh numeric group'              => [
				'1234/repo',
				'git@gitlab.com:1234/repo.git',
				'https://gitlab.com/1234/repo/-/raw/main/composer.json',
			],
			'gitlab ssh leading slash'              => [
				'sub/repo',
				'git@gitlab.com:/group/sub/repo.git',
				'https://gitlab.com/group/sub/repo/-/raw/main/composer.json',
			],
			'gitlab ssh scheme'                     => [
				'sub/repo',
				'ssh://git@gitlab.com/group/sub/repo.git',
				'https://gitlab.com/group/sub/repo/-/raw/main/composer.json',
			],
			'gitlab ssh scheme with port'           => [
				'sub/Repo',
				'ssh://git@GitLab.com:2222/group/sub/Repo.git',
				'https://gitlab.com/group/sub/Repo/-/raw/main/composer.json',
			],
			'gitlab repo with .git inside'          => [
				'group/my.git-repo',
				'https://gitlab.com/group/my.git-repo.git',
				'https://gitlab.com/group/my.git-repo/-/raw/main/composer.json',
			],
			'gitlab userinfo lookalike'             => [
				'group/repo',
				'https://gitlabXcom:token@gitlab.com/group/repo.git',
				'https://gitlab.com/group/repo/-/raw/main/composer.json',
			],
			'gitlab userinfo on non-gitlab host'    => [
				'group/repo',
				'https://gitlab.com:secret@example.com/group/repo.git',
				'https://raw.githubusercontent.com/group/repo/main/composer.json',
			],
			'non-gitlab lookalike host'             => [
				'group/repo',
				'https://gitlabXcom/group/repo.git',
				'https://raw.githubusercontent.com/group/repo/main/composer.json',
			],
			'non-gitlab lookalike ssh'              => [
				'group/repo',
				'git@gitlabXcom:group/repo.git',
				'https://raw.githubusercontent.com/group/repo/main/composer.json',
			],
			'github https'                          => [
				'vendor/repo',
				'https://github.com/vendor/repo.git',
				'https://raw.githubusercontent.com/vendor/repo/main/composer.json',
			],
		];
	}

	/**
	 * @dataProvider data_invalid_gitlab_urls
	 */
	#[DataProvider( 'data_invalid_gitlab_urls' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function test_check_git_package_name_rejects_invalid_gitlab_url( string $url ): void {
		$method    = $this->get_accessible_method( 'check_git_package_name' );
		$exception = null;

		try {
			$method->invoke( new Package_Command(), 'group/repo', $url, 'dev-main', false );
		} catch ( ExitException $e ) {
			$exception = $e;
		}

		$this->assertInstanceOf( ExitException::class, $exception );
		$this->assertSame( 1, $exception->getCode() );

		$logger = WP_CLI::get_logger();
		$this->assertInstanceOf( Execution::class, $logger );
		$this->assertStringContainsString( "Error: Couldn't parse package name from expected path '<name>/<package>'.", $logger->stderr );
		$this->assertStringNotContainsString( 'secret', $logger->stderr );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_invalid_gitlab_urls(): array {
		return [
			'https empty path'                  => [ 'https://gitlab.com/' ],
			'https no path'                     => [ 'https://gitlab.com' ],
			'https only .git'                   => [ 'https://gitlab.com/.git' ],
			'https only .git with userinfo'     => [ 'https://user:secret@gitlab.com/.git' ],
			'https missing .git suffix'         => [ 'https://gitlab.com/group/repo' ],
			'https single segment'              => [ 'https://gitlab.com/repo.git' ],
			'https trailing slash before .git'  => [ 'https://gitlab.com/group/.git' ],
			'https query .git without path git' => [ 'https://gitlab.com/group/repo?foo=.git' ],
			'ssh missing .git suffix'           => [ 'git@gitlab.com:group/repo' ],
			'ssh only .git'                     => [ 'git@gitlab.com:.git' ],
			'ssh slash and .git'                => [ 'git@gitlab.com:/.git' ],
			'ssh single segment'                => [ 'git@gitlab.com:repo.git' ],
		];
	}

	/**
	 * @dataProvider data_get_github_default_branch
	 */
	#[DataProvider( 'data_get_github_default_branch' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function test_get_github_default_branch_request_url( string $package_name, string $expected_request_url ): void {
		$actual = $this->capture_request_url( 'get_github_default_branch', $package_name, false );
		$this->assertSame( $expected_request_url, $actual );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function data_get_github_default_branch(): array {
		return [
			'short name'                   => [
				'vendor/repo',
				'https://api.github.com/repos/vendor/repo',
			],
			'github https'                 => [
				'https://github.com/vendor/repo.git',
				'https://api.github.com/repos/vendor/repo',
			],
			'github https mixed-case host' => [
				'https://GitHub.com/vendor/repo.git',
				'https://api.github.com/repos/vendor/repo',
			],
			'github https uppercase .GIT'  => [
				'https://github.com/vendor/repo.GIT',
				'https://api.github.com/repos/vendor/repo',
			],
			'github ssh mixed-case host'   => [
				'git@GitHub.com:vendor/repo.git',
				'https://api.github.com/repos/vendor/repo',
			],
			'github unescaped dot suffix'  => [
				'https://github.com/vendor/repoXgit',
				'https://api.github.com/repos/https://github.com/vendor/repoXgit',
			],
		];
	}

	/**
	 * @param string $method_name Private method name on Package_Command.
	 * @param mixed  ...$args     Arguments to pass to the method.
	 */
	private function capture_request_url( string $method_name, ...$args ): string {
		$method = $this->get_accessible_method( $method_name );

		try {
			$method->invoke( new Package_Command(), ...$args );
		} catch ( RuntimeException $e ) {
			$message = $e->getMessage();
			if ( 0 === strpos( $message, self::INTERCEPT_PREFIX ) ) {
				return substr( $message, strlen( self::INTERCEPT_PREFIX ) );
			}
			throw $e;
		}

		$this->fail( sprintf( 'Expected %s() to trigger an HTTP request.', $method_name ) );
	}

	/**
	 * @param string $method_name Private method name on Package_Command.
	 */
	private function get_accessible_method( string $method_name ): ReflectionMethod {
		$method = new ReflectionMethod( 'Package_Command', $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			// @phpstan-ignore method.deprecated (Required on PHP < 8.1; deprecated in PHP 8.5.)
			$method->setAccessible( true );
		}

		return $method;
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
