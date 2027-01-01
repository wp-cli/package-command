<?php

use WP_CLI\Package\ComposerPhar;
use WP_CLI\Package\InstalledPackages;
use WP_CLI\Package\PackageIndex;
use WP_CLI\Extractor;
use WP_CLI\Utils;
use WP_CLI\Path;
use WP_CLI\JsonManipulator;

/**
 * Lists, installs, and removes WP-CLI packages.
 *
 * WP-CLI packages are community-maintained projects built on WP-CLI. They can
 * contain WP-CLI commands, but they can also just extend WP-CLI in some way.
 *
 * Composer is downloaded on first use to the WP-CLI cache (`WP_CLI_CACHE_DIR`).
 * Set `WP_CLI_COMPOSER_BINARY` to a readable Composer Phar or executable to use
 * an existing installation instead.
 *
 * Learn how to create your own command from the
 * [Commands Cookbook](https://make.wordpress.org/cli/handbook/guides/commands-cookbook/)
 *
 * ## EXAMPLES
 *
 *     # List installed packages.
 *     $ wp package list
 *     +-----------------------+------------------+----------+-----------+----------------+
 *     | name                  | authors          | version  | update    | update_version |
 *     +-----------------------+------------------+----------+-----------+----------------+
 *     | wp-cli/server-command | Daniel Bachhuber | dev-main | available | 2.x-dev        |
 *     +-----------------------+------------------+----------+-----------+----------------+
 *
 *     # Install the latest stable version of the package.
 *     $ wp package install wp-cli/server-command
 *     Installing package wp-cli/server-command (^2.0)
 *     Updating /home/person/.wp-cli/packages/composer.json to require the package...
 *     Using Composer to install the package...
 *     ---
 *     Loading composer repositories with package information
 *     Updating dependencies
 *     Resolving dependencies through SAT
 *     Dependency resolution completed in 0.005 seconds
 *     Analyzed 732 packages to resolve dependencies
 *     Analyzed 1034 rules to resolve dependencies
 *      - Installing package
 *     Writing lock file
 *     Generating autoload files
 *     ---
 *     Success: Package installed.
 *
 *     # Uninstall package.
 *     $ wp package uninstall wp-cli/server-command
 *     Removing require statement for package 'wp-cli/server-command' from /home/person/.wp-cli/packages/composer.json
 *     Removing repository details from /home/person/.wp-cli/packages/composer.json
 *     Removing package directories and regenerating autoloader...
 *     Success: Uninstalled package.
 *
 * @package WP-CLI
 *
 * @when before_wp_load
 */
class Package_Command extends WP_CLI_Command {

	const PACKAGE_INDEX_URL = 'https://wp-cli.org/package-index/';

	const DEFAULT_DEV_BRANCH_CONSTRAINTS = 'dev-main || dev-master || dev-trunk';

	/**
	 * Default author data used while creating default WP-CLI packages composer.json.
	 *
	 * @var array{name: string, email: string}
	 */
	private $author_data = [
		'name'  => 'WP-CLI',
		'email' => 'noreply@wpcli.org',
	];

	/**
	 * Default repository data used while creating default WP-CLI packages composer.json.
	 * @var array{type: string, url: string, canonical: bool}
	 */
	private $composer_type_package = [
		'type'      => 'composer',
		'url'       => self::PACKAGE_INDEX_URL,
		'canonical' => false,
	];

	/**
	 * Browses WP-CLI packages available for installation.
	 *
	 * Lists packages available for installation from the [Package Index](http://wp-cli.org/package-index/).
	 * Although the package index will remain in place for backward compatibility reasons, it has been
	 * deprecated and will not be updated further. Please refer to https://github.com/wp-cli/ideas/issues/51
	 * to read about its potential replacement.
	 *
	 * ## OPTIONS
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - ids
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each package:
	 *
	 * * name
	 * * description
	 * * authors
	 * * version
	 *
	 * There are no optionally available fields.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp package browse --format=yaml
	 *     ---
	 *     10up/mu-migration:
	 *       name: 10up/mu-migration
	 *       description: A set of WP-CLI commands to support the migration of single WordPress instances to multisite
	 *       authors: Nícholas André
	 *       version: dev-main, dev-develop
	 *     aaemnnosttv/wp-cli-dotenv-command:
	 *       name: aaemnnosttv/wp-cli-dotenv-command
	 *       description: Dotenv commands for WP-CLI
	 *       authors: Evan Mattson
	 *       version: v0.1, v0.1-beta.1, v0.2, dev-main, dev-dev, dev-develop, dev-tests/behat
	 *     aaemnnosttv/wp-cli-http-command:
	 *       name: aaemnnosttv/wp-cli-http-command
	 *       description: WP-CLI command for using the WordPress HTTP API
	 *       authors: Evan Mattson
	 *       version: dev-main
	 *
	 * @param array<string>                           $_          Positional arguments. Unused.
	 * @param array{fields?: string, format?: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function browse( $_, $assoc_args ) {
		$this->set_composer_auth_env_var();
		if ( empty( $assoc_args['format'] ) || 'table' === $assoc_args['format'] ) {
			WP_CLI::line( WP_CLI::colorize( '%CAlthough the package index will remain in place for backward compatibility reasons, it has been deprecated and will not be updated further. Please refer to https://github.com/wp-cli/ideas/issues/51 to read about its potential replacement.%n' ) );
		}
		$this->show_packages( 'browse', $this->get_community_packages(), $assoc_args );
	}

	/**
	 * Installs a WP-CLI package.
	 *
	 * Packages are required to be a valid Composer package, and can be
	 * specified as:
	 *
	 * * Package name, such as `wp-cli/server-command`.
	 * * Git URL accessible by the current shell user.
	 * * Path to a directory on the local machine.
	 * * Local or remote .zip file.
	 *
	 * A package name is looked up in WP-CLI's package index, which is deprecated,
	 * and then on Packagist. If neither has it, WP-CLI tries
	 * `https://github.com/<package-name>.git` and then
	 * `https://gitlab.com/<package-name>.git`. Set the `GITHUB_TOKEN` or
	 * `GITLAB_TOKEN` environment variable to avoid rate limiting on that check.
	 *
	 * Packages are installed to `~/.wp-cli/packages/` by default. Use the
	 * `WP_CLI_PACKAGES_DIR` environment variable to provide a custom path.
	 *
	 * When installing a local directory, WP-CLI simply registers a
	 * reference to the directory. If you move or delete the directory, WP-CLI's
	 * reference breaks.
	 *
	 * When installing a .zip file, WP-CLI extracts the package to
	 * `~/.wp-cli/packages/local/<package-name>`.
	 *
	 * If Github token authorization is required, a GitHub Personal Access Token
	 * (https://github.com/settings/tokens) can be used. The following command
	 * will add a GitHub Personal Access Token to Composer's global configuration:
	 * composer config -g github-oauth.github.com <GITHUB_TOKEN>
	 * Once this has been added, the value used for <GITHUB_TOKEN> will be used
	 * for future authorization requests.
	 *
	 * ## OPTIONS
	 *
	 * <name|git|path|zip>
	 * : Name, git URL, directory path, or .zip file for the package to install.
	 * Names can optionally include a version constraint
	 * (e.g. wp-cli/server-command:@stable).
	 *
	 * [--insecure]
	 * : Retry downloads without certificate validation if TLS handshake fails. Note: This makes the request vulnerable to a MITM attack.
	 *
	 * [--interaction]
	 * : Control interactive mode. Use `--no-interaction` to disable prompts (interactive by default). Useful for scripting.
	 *
	 * ## EXAMPLES
	 *
	 *     # Install the latest stable version of a package.
	 *     $ wp package install runcommand/hook
	 *
	 *     # Install a specific version.
	 *     $ wp package install wp-cli/server-command:2.0.0
	 *
	 *     # Install with caret operator (allows non-breaking updates).
	 *     $ wp package install wp-cli/server-command:^1.0
	 *
	 *     # Install with tilde operator (allows patch-level updates).
	 *     $ wp package install wp-cli/server-command:~1.2
	 *
	 *     # Install the latest stable version (explicitly specified).
	 *     $ wp package install wp-cli/server-command:@stable
	 *
	 *     # Install from a development branch.
	 *     $ wp package install wp-cli/server-command:dev-main
	 *
	 *     # Install a package hosted at a GitLab.com URL.
	 *     $ wp package install https://gitlab.com/foo/wp-cli-bar-command.git
	 *
	 *     # Install a package in a .zip file.
	 *     $ wp package install google-sitemap-generator-cli.zip
	 *
	 * @param array<string>                             $args       Positional arguments.
	 * @param array{insecure?: bool, interaction?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function install( $args, $assoc_args ) {
		list( $package_name ) = $args;

		$insecure    = (bool) Utils\get_flag_value( $assoc_args, 'insecure', false );
		$interaction = (bool) Utils\get_flag_value( $assoc_args, 'interaction', true );

		if ( ! $interaction ) {
			$this->set_non_interactive_mode();
		}

		$this->set_composer_auth_env_var();
		$git_package = false;
		$dir_package = false;
		$version     = '';
		// Append .git suffix for GitHub/GitLab URLs that are missing it.
		$package_name = $this->maybe_add_git_suffix( $package_name );
		// Parse version suffix from a git URL (e.g. https://github.com/vendor/package.git:dev-main).
		if ( preg_match( '#^(.+\.git):([^:]+)$#i', $package_name, $url_version_matches ) ) {
			$package_name = $url_version_matches[1];
			$version      = $url_version_matches[2];
		}
		if ( $this->is_git_repository( $package_name ) ) {
			if ( '' === $version ) {
				if ( preg_match( '#^(?:https?://github\.com/|git@github\.com:)#i', $package_name ) ) {
					$version = "dev-{$this->get_github_default_branch( $package_name, $insecure )}";
				} else {
					$version = '@stable';
				}
			}
			$git_package = $package_name;
			$matches     = [];
			if ( preg_match( '#([^:\/]+\/[^\/]+)\.git$#i', $package_name, $matches ) ) {
				$extracted_package_name = $matches[1];
				if ( '@stable' === $version ) {
					$version = $this->resolve_stable_version( $extracted_package_name, $insecure );
				}
				$package_name = $this->check_git_package_name( $extracted_package_name, $package_name, $version, $insecure );
			} else {
				WP_CLI::error( "Couldn't parse package name from expected path '<name>/<package>'." );
			}
		} elseif ( ( false !== strpos( $package_name, '://' ) && false !== stripos( $package_name, '.zip' ) )
			|| ( pathinfo( $package_name, PATHINFO_EXTENSION ) === 'zip' && is_file( $package_name ) ) ) {
			// Download the remote ZIP file to a temp directory
			$temp = false;
			if ( false !== strpos( $package_name, '://' ) ) {
				$temp         = Utils\make_temp_file( 'wp-cli-package_', '.zip' );
				$options      = [
					'timeout'       => 600,
					'filename'      => $temp,
					'insecure'      => $insecure,
					'halt_on_error' => false, // Handle failures here so the temp file is cleaned up.
				];
				$gitlab_token = getenv( 'GITLAB_TOKEN' ); // Use GITLAB_TOKEN if available to avoid authorization failures or rate-limiting.
				$headers      = $gitlab_token && 'gitlab.com' === strtolower( (string) Utils\parse_url( $package_name, PHP_URL_HOST ) ) ? [ 'PRIVATE-TOKEN' => $gitlab_token ] : [];
				try {
					$response = Utils\http_request( 'GET', $package_name, null, $headers, $options );
				} catch ( Exception $e ) {
					@unlink( $temp ); // @codingStandardsIgnoreLine
					WP_CLI::error( $e->getMessage() );
				}
				if ( 20 !== (int) substr( (string) $response->status_code, 0, 2 ) ) {
					@unlink( $temp ); // @codingStandardsIgnoreLine
					WP_CLI::error( sprintf( "Couldn't download package from '%s' (HTTP code %d).", $package_name, (int) $response->status_code ) );
				}
				$package_name = $temp;
			}
			$dir_package = Utils\make_temp_dir( 'wp-cli-package_' );
			try {
				// Extract the package to get the package name
				Extractor::extract( $package_name, $dir_package );
				if ( $temp ) {
					unlink( $temp );
					$temp = false;
				}
				list( $package_name, $version ) = self::get_package_name_and_version_from_dir_package( $dir_package );
				// Move to a location based on the package name
				$local_dir          = rtrim( WP_CLI::get_runner()->get_packages_dir_path(), '/' ) . '/local/';
				$actual_dir_package = $local_dir . str_replace( '/', '-', $package_name );
				// Guard against path traversal: ensure destination stays within local_dir.
				if ( ! self::is_child_path( $actual_dir_package, $local_dir ) ) {
					throw new Exception( 'Invalid package: resolved destination path escapes the packages directory.' );
				}
				Extractor::copy_overwrite_files( $dir_package, $actual_dir_package );
				Extractor::rmdir( $dir_package );
				// Behold, the extracted package
				$dir_package = $actual_dir_package;
			} catch ( Exception $e ) {
				if ( $temp ) {
					unlink( $temp );
				}
				if ( file_exists( $dir_package ) ) {
					try {
						Extractor::rmdir( $dir_package );
					} catch ( Exception $rmdir_e ) {
						WP_CLI::warning( $rmdir_e->getMessage() );
					}
				}
				WP_CLI::error( $e->getMessage() );
			}
		} elseif ( is_dir( $package_name ) && file_exists( $package_name . '/composer.json' ) ) {
			$dir_package = $package_name;
			if ( ! Path::is_absolute( $dir_package ) ) {
				$dir_package = getcwd() . DIRECTORY_SEPARATOR . $dir_package;
			}
			list( $package_name, $version ) = self::get_package_name_and_version_from_dir_package( $dir_package );
		} else {
			if ( false !== strpos( $package_name, ':' ) ) {
				list( $package_name, $version ) = explode( ':', $package_name );
			}
			$package = $this->get_package_by_shortened_identifier( $package_name, $insecure );
			if ( ! $package ) {
				WP_CLI::error( sprintf( "Invalid package: shortened identifier '%s' not found.", $package_name ) );
			}
			if ( is_string( $package ) ) {
				if ( $this->is_git_repository( $package ) ) {
					$git_package = $package;

					if ( '' === $version ) {
						$version = '@stable';
					}

					if ( '@stable' === $version ) {
						$version = $this->resolve_stable_version( $package_name, $insecure );
					}
					$package_name = $this->check_github_package_name( $package_name, $version, $insecure );
				} else {
					$package_name = $package;
				}
			}
		}

		$package_name = function_exists( 'mb_strtolower' )
			? mb_strtolower( $package_name )
			: strtolower( $package_name );

		if ( '' === $version ) {
			$version = self::DEFAULT_DEV_BRANCH_CONSTRAINTS;
		}

		$bundled_packages = self::get_bundled_packages();
		if ( isset( $bundled_packages[ $package_name ] ) ) {
			WP_CLI::warning(
				sprintf(
					"Package '%s' is already bundled with WP-CLI (%s); the bundled version takes precedence over installed packages. To test a custom copy of a bundled command, use '--require' or 'wp-cli.yml' instead.",
					$package_name,
					$bundled_packages[ $package_name ]
				)
			);
		}

		WP_CLI::log( sprintf( 'Installing package %s (%s)', $package_name, $version ) );

		// Read the WP-CLI packages composer.json and do some initial error checking.
		list( $json_path, $composer_backup, $composer_backup_decoded ) = $this->get_composer_json_path_backup_decoded();

		// Revert on shutdown if `$revert` is true (set to false on success).
		$revert = true;
		$this->register_revert_shutdown_function( $json_path, $composer_backup, $revert );

		// Add the 'require' to composer.json
		WP_CLI::log( sprintf( 'Updating %s to require the package...', Path::normalize( $json_path ) ) );
		$json_manipulator    = new JsonManipulator( $composer_backup );
		$required_packages   = array_map( 'strval', array_keys( is_array( $composer_backup_decoded['require'] ?? null ) ? $composer_backup_decoded['require'] : [] ) );
		$required_packages[] = $package_name;
		$this->sync_root_metadata( $json_manipulator, $required_packages, $bundled_packages );
		$json_manipulator->addLink( 'require', $package_name, $version, false /*sortPackages*/, true /*caseInsensitive*/ );
		$json_manipulator->addConfigSetting( 'secure-http', true );

		if ( $git_package ) {
			WP_CLI::log( sprintf( 'Registering %s as a VCS repository...', $git_package ) );
			$package_args = [
				'type' => 'vcs',
				'url'  => $git_package,
			];
			$json_manipulator->addSubNode(
				'repositories',
				$package_name,
				$package_args,
				true /*caseInsensitive*/
			);
		} elseif ( $dir_package ) {
			WP_CLI::log( sprintf( 'Registering %s as a path repository...', $dir_package ) );
			$package_args = [
				'type' => 'path',
				'url'  => $dir_package,
			];
			$json_manipulator->addSubNode(
				'repositories',
				$package_name,
				$package_args,
				true /*caseInsensitive*/
			);
		}
		// If the composer file does not contain the current package index repository, refresh the repository definition.
		$wp_cli_repo = is_array( $composer_backup_decoded['repositories'] ?? null ) && is_array( $composer_backup_decoded['repositories']['wp-cli'] ?? null )
			? $composer_backup_decoded['repositories']['wp-cli']
			: [];
		if ( empty( $wp_cli_repo['url'] )
			|| self::PACKAGE_INDEX_URL !== $wp_cli_repo['url']
			|| ( $wp_cli_repo['canonical'] ?? true ) !== false ) {
			WP_CLI::log( 'Updating package index repository url...' );
			$json_manipulator->addRepository(
				'wp-cli',
				$this->composer_type_package
			);
		}

		file_put_contents( $json_path, $json_manipulator->getContents() );
		// Try running the installer, but revert composer.json if failed
		WP_CLI::log( 'Using Composer to install the package...' );
		WP_CLI::log( '---' );
		$res = false;
		try {
			$res = ( new ComposerPhar( $insecure ) )->run( [ 'update', '--prefer-source' ], dirname( $json_path ) );
		} catch ( Exception $e ) {
			WP_CLI::warning( $e->getMessage() );
		}

		// TODO: The --insecure flag should cause another Composer run with verify disabled.

		WP_CLI::log( '---' );

		if ( 0 === $res ) {
			$revert = false;
			WP_CLI::success( 'Package installed.' );
		} else {
			$res_msg = false === $res ? '' : " (Composer return code {$res})"; // False: Composer never started.
			WP_CLI::debug( "composer.json content:\n" . file_get_contents( $json_path ), 'packages' );
			WP_CLI::error( "Package installation failed{$res_msg}." );
		}
	}

	/**
	 * Lists installed WP-CLI packages.
	 *
	 * ## OPTIONS
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - ids
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * [--skip-update-check]
	 * : Skip checking for updates. This is faster and avoids authentication issues with GitHub or Composer repositories.
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each package:
	 *
	 * * name
	 * * authors
	 * * version
	 * * update
	 * * update_version
	 *
	 * These fields are optionally available:
	 *
	 * * description
	 *
	 * ## EXAMPLES
	 *
	 *     # List installed packages.
	 *     $ wp package list
	 *     +-----------------------+------------------+----------+-----------+----------------+
	 *     | name                  | authors          | version  | update    | update_version |
	 *     +-----------------------+------------------+----------+-----------+----------------+
	 *     | wp-cli/server-command | Daniel Bachhuber | dev-main | available | 2.x-dev        |
	 *     +-----------------------+------------------+----------+-----------+----------------+
	 *
	 *     # List installed packages without checking for updates.
	 *     $ wp package list --skip-update-check
	 *     +-----------------------+------------------+----------+--------+----------------+
	 *     | name                  | authors          | version  | update | update_version |
	 *     +-----------------------+------------------+----------+--------+----------------+
	 *     | wp-cli/server-command | Daniel Bachhuber | dev-main | none   |                |
	 *     +-----------------------+------------------+----------+--------+----------------+
	 *
	 * @subcommand list
	 *
	 * @param array<string>                                                       $args       Positional arguments. Unused.
	 * @param array{fields?: string, format?: string, 'skip-update-check'?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$this->set_composer_auth_env_var();
		$this->show_packages( 'list', $this->get_installed_packages(), $assoc_args );
	}

	/**
	 * Gets the path to an installed WP-CLI package, or the package directory.
	 *
	 * If you want to contribute to a package, this is a great way to jump to it.
	 *
	 * ## OPTIONS
	 *
	 * [<name>]
	 * : Name of the package to get the directory for.
	 *
	 * ## EXAMPLES
	 *
	 *     # Get package path.
	 *     $ wp package path
	 *     /home/person/.wp-cli/packages/
	 *
	 *     # Get path to an installed package.
	 *     $ wp package path wp-cli/server-command
	 *     /home/person/.wp-cli/packages/vendor/wp-cli/server-command
	 *
	 *     # Change directory to package path.
	 *     $ cd $(wp package path) && pwd
	 *     /home/vagrant/.wp-cli/packages
	 *
	 * @param array<string> $args Positional arguments.
	 * @return void
	 */
	public function path( $args ) {
		$packages_dir = WP_CLI::get_runner()->get_packages_dir_path();
		if ( ! empty( $args ) ) {
			$packages_dir .= 'vendor' . DIRECTORY_SEPARATOR . $args[0];
			if ( ! is_dir( $packages_dir ) ) {
				WP_CLI::error( 'Invalid package name.' );
			}
		}
		WP_CLI::line( Path::normalize( $packages_dir ) );
	}

	/**
	 * Gets information about an installed WP-CLI package.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : Name of the package to get information for.
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * [--skip-update-check]
	 * : Skip checking for updates. This is faster and avoids authentication issues with GitHub or Composer repositories.
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each package:
	 *
	 * * name
	 * * authors
	 * * version
	 * * update
	 * * update_version
	 *
	 * These fields are optionally available:
	 *
	 * * description
	 *
	 * ## EXAMPLES
	 *
	 *     # Get information about an installed package.
	 *     $ wp package get wp-cli/scaffold-package-command
	 *     +----------------+---------------------------------+
	 *     | Field          | Value                           |
	 *     +----------------+---------------------------------+
	 *     | name           | wp-cli/scaffold-package-command |
	 *     | authors        | Daniel Bachhuber                |
	 *     | version        | dev-main                        |
	 *     | update         | available                       |
	 *     | update_version | 2.x-dev                         |
	 *     +----------------+---------------------------------+
	 *
	 *     # Get the version of a package.
	 *     $ wp package get wp-cli/server-command --fields=version --format=json
	 *     {"version":"dev-main"}
	 *
	 * @param array<string>                                                       $args       Positional arguments.
	 * @param array{fields?: string, format?: string, 'skip-update-check'?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function get( $args, $assoc_args ) {
		list( $package_name ) = $args;
		$this->set_composer_auth_env_var();

		$package = $this->get_installed_package_by_name( $package_name );
		if ( false === $package ) {
			WP_CLI::error( sprintf( "Package '%s' is not installed.", $package_name ) );
		}

		$skip_update_check = Utils\get_flag_value( $assoc_args, 'skip-update-check', false );
		$package_output    = InstalledPackages::with_update( $package, $skip_update_check ? [] : $this->get_outdated_packages() );

		$default_fields = [
			'name',
			'authors',
			'version',
			'update',
			'update_version',
		];

		$defaults   = [
			'fields' => implode( ',', $default_fields ),
			'format' => 'table',
		];
		$assoc_args = array_merge( $defaults, $assoc_args );

		$formatter = new \WP_CLI\Formatter( $assoc_args );
		$formatter->display_item( $package_output );
	}

	/**
	 * Updates installed WP-CLI packages to their latest version.
	 *
	 * [<package-name>...]
	 * : One or more package names to update. If not specified, all packages will be updated.
	 *
	 * [--insecure]
	 * : Retry downloads without certificate validation if TLS handshake fails. Note: This makes the request vulnerable to a MITM attack.
	 *
	 * [--interaction]
	 * : Control interactive mode. Use `--no-interaction` to disable prompts (interactive by default). Useful for scripting.
	 *
	 * ## EXAMPLES
	 *
	 *     # Update all packages.
	 *     $ wp package update
	 *     Using Composer to update packages...
	 *     ---
	 *     Loading composer repositories with package information
	 *     Updating dependencies
	 *     Resolving dependencies through SAT
	 *     Dependency resolution completed in 0.074 seconds
	 *     Analyzed 1062 packages to resolve dependencies
	 *     Analyzed 22383 rules to resolve dependencies
	 *     Writing lock file
	 *     Generating autoload files
	 *     ---
	 *     Success: Packages updated.
	 *
	 *     # Update a specific package.
	 *     $ wp package update wp-cli/server-command
	 *     Using Composer to update packages...
	 *     ---
	 *     Loading composer repositories with package information
	 *     Updating dependencies
	 *     Writing lock file
	 *     Generating autoload files
	 *     ---
	 *     Success: Package updated successfully.
	 *
	 * @param array<string>                             $args       Positional arguments. One or more package names to update.
	 * @param array{interaction?: bool, insecure?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function update( $args, $assoc_args = [] ) {
		$interaction = (bool) Utils\get_flag_value( $assoc_args, 'interaction', true );
		$insecure    = (bool) Utils\get_flag_value( $assoc_args, 'insecure', false );

		if ( ! $interaction ) {
			$this->set_non_interactive_mode();
		}

		$this->set_composer_auth_env_var();

		// Validate package names if provided
		$packages_to_update = [];
		if ( ! empty( $args ) ) {
			// Look up and report each package once, even if it was named more than once.
			foreach ( array_unique( $args ) as $package_name ) {
				$package = $this->get_installed_package_by_name( $package_name );
				if ( false === $package ) {
					WP_CLI::error( sprintf( "Package '%s' is not installed.", $package_name ) );
				}
				// Use the package's pretty name (case-sensitive) from composer
				$packages_to_update[] = $package['name'];
			}
		}

		$this->get_installed_packages(); // Validate composer.json before starting the child.
		list( $json_path, $composer_backup, $composer_backup_decoded ) = $this->get_composer_json_path_backup_decoded();

		$packages_dir      = dirname( $json_path );
		$installed_path    = $packages_dir . '/vendor/composer/installed.json';
		$before            = InstalledPackages::read( $installed_path );
		$updated_packages  = [];
		$previous_version  = isset( $composer_backup_decoded['version'] ) && is_string( $composer_backup_decoded['version'] ) ? $composer_backup_decoded['version'] : '';
		$current_version   = self::get_wp_cli_version_composer();
		$bundled_packages  = self::get_bundled_packages();
		$required_packages = array_map( 'strval', array_keys( is_array( $composer_backup_decoded['require'] ?? null ) ? $composer_backup_decoded['require'] : [] ) );

		foreach ( $required_packages as $required_package ) {
			$lc_name = strtolower( $required_package );
			if ( isset( $bundled_packages[ $lc_name ] ) ) {
				WP_CLI::warning(
					sprintf(
						"Package '%s' is already bundled with WP-CLI (%s); the bundled version takes precedence over installed packages. Consider running 'wp package uninstall %s'.",
						$required_package,
						$bundled_packages[ $lc_name ],
						$required_package
					)
				);
			}
		}

		// Revert composer.json on shutdown if `$revert` is true (set to false on success).
		$revert           = false;
		$json_manipulator = new JsonManipulator( $composer_backup );
		$this->sync_root_metadata( $json_manipulator, $required_packages, $bundled_packages );
		$updated_json = $json_manipulator->getContents();
		if ( $updated_json !== $composer_backup ) {
			$revert = true;
			$this->register_revert_shutdown_function( $json_path, $composer_backup, $revert );
			if ( strlen( $updated_json ) !== file_put_contents( $json_path, $updated_json ) ) {
				WP_CLI::error( sprintf( 'Failed to write %s.', Path::normalize( $json_path ) ) );
			}
		}

		WP_CLI::log( 'Using Composer to update packages...' );
		WP_CLI::log( '---' );
		$res = false;
		try {
			$res = ( new ComposerPhar( $insecure ) )->run( array_merge( [ 'update' ], $packages_to_update, [ '--prefer-source' ] ), $packages_dir );
		} catch ( Exception $e ) {
			WP_CLI::warning( $e->getMessage() );
		}
		WP_CLI::log( '---' );

		// Composer succeeded; what it changed is a report, and an unreadable report does not undo the update.
		$report = true;
		if ( 0 === $res ) {
			$revert = false;
			try {
				foreach ( InstalledPackages::read( $installed_path ) as $name => $package ) {
					if ( isset( $before[ $name ] ) && ( $before[ $name ]['version'] !== $package['version'] || $before[ $name ]['source_reference'] !== $package['source_reference'] ) ) {
						$updated_packages[] = $name;
					}
				}
			} catch ( Exception $e ) {
				WP_CLI::warning( $e->getMessage() );
				$report = false;
			}
		}

		// TODO: The --insecure flag should cause another Composer run with verify disabled.

		if ( 0 === $res ) {
			$num_packages = count( $packages_to_update );
			if ( $num_packages > 0 && $report ) {
				// When specific packages were requested, report on actual updates
				$num_updated = count( array_intersect( $packages_to_update, $updated_packages ) );
				if ( 0 === $num_updated ) {
					if ( 1 === $num_packages ) {
						WP_CLI::success( 'Package already at latest version.' );
					} else {
						WP_CLI::success( 'Packages already at latest versions.' );
					}
				} elseif ( $num_updated === $num_packages ) {
					if ( 1 === $num_packages ) {
						WP_CLI::success( 'Package updated successfully.' );
					} else {
						WP_CLI::success( sprintf( 'All %d packages updated successfully.', $num_packages ) );
					}
				} else {
					WP_CLI::success( sprintf( 'Updated %d of %d packages.', $num_updated, $num_packages ) );
				}
			} else {
				WP_CLI::success( 'Packages updated.' );
			}
		} else {
			if ( '' !== $previous_version && $previous_version !== $current_version ) {
				WP_CLI::warning(
					sprintf(
						"Some installed packages may not be compatible with WP-CLI %s (packages composer.json was last updated for %s). Run 'wp package list --skip-update-check' and uninstall or reinstall incompatible packages.",
						$current_version,
						$previous_version
					)
				);
			}
			$res_msg = false === $res ? '' : " (Composer return code {$res})"; // False: Composer never started.
			WP_CLI::error( "Failed to update packages{$res_msg}." );
		}
	}

	/**
	 * Uninstalls a WP-CLI package.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : Name of the package to uninstall.
	 *
	 * [--insecure]
	 * : Retry downloads without certificate validation if TLS handshake fails. Note: This makes the request vulnerable to a MITM attack.
	 *
	 * [--interaction]
	 * : Control interactive prompts. Use `--no-interaction` to disable interactive questions (useful for scripting).
	 *
	 * ## EXAMPLES
	 *
	 *     # Uninstall package.
	 *     $ wp package uninstall wp-cli/server-command
	 *     Removing require statement for package 'wp-cli/server-command' from /home/person/.wp-cli/packages/composer.json
	 *     Removing repository details from /home/person/.wp-cli/packages/composer.json
	 *     Removing package directories and regenerating autoloader...
	 *     Success: Uninstalled package.
	 *
	 * @param array<string>                             $args       Positional arguments.
	 * @param array{insecure?: bool, interaction?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function uninstall( $args, $assoc_args ) {
		list( $package_name ) = $args;

		$insecure    = (bool) Utils\get_flag_value( $assoc_args, 'insecure', false );
		$interaction = (bool) Utils\get_flag_value( $assoc_args, 'interaction', true );

		if ( ! $interaction ) {
			$this->set_non_interactive_mode();
		}

		$this->set_composer_auth_env_var();
		$package = $this->get_installed_package_by_name( $package_name );
		if ( false === $package ) {
			$package_name = $this->get_package_by_shortened_identifier( $package_name, $insecure );
			if ( false === $package_name ) {
				WP_CLI::error( 'Package not installed.' );
			}
			$matches = [];
			if ( preg_match( '#^(?:https?://github\.com/|git@github\.com:)(?<repo_name>.*?)\.git$#i', $package_name, $matches ) ) {
				$version      = "dev-{$this->get_github_default_branch( $package_name, $insecure )}";
				$package_name = $this->check_git_package_name( $matches['repo_name'], $package_name, $version, $insecure );
			} elseif ( preg_match( '#^(?:https?://gitlab\.com/|git@gitlab\.com:)(?<repo_name>.*?)\.git$#i', $package_name, $matches ) ) {
				$package_name = $this->check_gitlab_package_name( $matches['repo_name'], '', $insecure );
			}
		} else {
			$package_name = $package['name']; // Make sure package name is what's in composer.json.
		}

		// Read the WP-CLI packages composer.json and do some initial error checking.
		list( $json_path, $composer_backup ) = $this->get_composer_json_path_backup_decoded();

		// Revert on shutdown if `$revert` is true (set to false on success).
		$revert = true;
		$this->register_revert_shutdown_function( $json_path, $composer_backup, $revert );

		// Remove the 'require' from composer.json.
		WP_CLI::log( sprintf( 'Removing require statement for package \'%s\' from %s', $package_name, Path::normalize( $json_path ) ) );
		$manipulator = new JsonManipulator( $composer_backup );
		$manipulator->removeSubNode( 'require', $package_name, true /*caseInsensitive*/ );

		// Remove the 'repository' details from composer.json.
		WP_CLI::log( sprintf( 'Removing repository details from %s', Path::normalize( $json_path ) ) );
		$manipulator->removeSubNode( 'repositories', $package_name, true /*caseInsensitive*/ );

		file_put_contents( $json_path, $manipulator->getContents() );
		WP_CLI::log( 'Removing package directories and regenerating autoloader...' );
		WP_CLI::log( '---' );
		$res = false;
		try {
			$res = ( new ComposerPhar( $insecure ) )->run( [ 'update', '--prefer-source' ], dirname( $json_path ) );
		} catch ( Exception $e ) {
			WP_CLI::warning( $e->getMessage() );
		}
		WP_CLI::log( '---' );

		if ( 0 === $res ) {
			$revert = false;
			WP_CLI::success( 'Uninstalled package.' );
		} else {
			$res_msg = false === $res ? '' : " (Composer return code {$res})"; // False: Composer never started.
			WP_CLI::error( "Package removal failed{$res_msg}." );
		}
	}

	/**
	 * Checks if a given package is installed.
	 *
	 * Returns exit code 0 when installed, 1 when uninstalled.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The package to check.
	 *
	 * ## EXAMPLES
	 *
	 *     # Check whether "foo/bar" is installed; exit status 0 if installed, otherwise 1
	 *     $ wp package is-installed foo/bar
	 *     $ echo $?
	 *     1
	 *
	 * @subcommand is-installed
	 *
	 * @param array<string>        $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments. Unused.
	 * @return void
	 */
	public function is_installed( $args, $assoc_args ) {
		list( $package_name ) = $args;
		WP_CLI::halt( $this->get_installed_package_by_name( $package_name ) ? 0 : 1 );
	}

	/**
	 * Gets all of the community packages.
	 *
	 * @param bool $insecure Optional. Whether to insecurely retry downloads that failed TLS handshake. Defaults to false.
	 * @return array<string, array{name: string, description: string, authors: string, versions: list<int|string>}>
	 */
	private function get_community_packages( $insecure = false ) {
		static $community_packages;

		if ( null === $community_packages ) {
			try {
				$community_packages = ( new PackageIndex( $insecure ) )->packages();
			} catch ( Exception $e ) {
				WP_CLI::error( $e->getMessage() );
			}
		}

		return $community_packages;
	}

	/**
	 * Displays a set of packages
	 *
	 * @param 'list'|'browse'                                                                                                                                                             $context
	 * @param array<array-key, array{name: string, description: string, authors: string, version?: string, full_version?: string, source_reference?: string, versions?: list<int|string>}> $packages
	 * @param array{fields?: string, format?: string, 'skip-update-check'?: bool}                                                                                                         $assoc_args
	 * @return void
	 */
	private function show_packages( $context, $packages, $assoc_args ) {
		$default_fields = [];
		if ( 'list' === $context ) {
			$default_fields = [
				'name',
				'authors',
				'version',
				'update',
				'update_version',
			];
		} elseif ( 'browse' === $context ) {
			$default_fields = [
				'name',
				'description',
				'authors',
				'version',
			];
		}
		$defaults   = [
			'fields' => implode( ',', $default_fields ),
			'format' => 'table',
		];
		$assoc_args = array_merge( $defaults, $assoc_args );

		$skip_update_check = Utils\get_flag_value( $assoc_args, 'skip-update-check', false );
		$outdated          = 'list' === $context && ! $skip_update_check && $packages ? $this->get_outdated_packages() : [];
		$list              = [];
		foreach ( $packages as $package ) {
			$package_output = InstalledPackages::with_update( $package, $outdated );
			if ( 'browse' === $context ) {
				$package_output['version'] = implode( ', ', $package['versions'] ?? [] );
			}
			$package_output['pretty_name'] = $package['name']; // Deprecated but kept for BC with package-command 1.0.8.
			$list[ $package['name'] ]      = $package_output;
		}

		ksort( $list );
		if ( 'ids' === $assoc_args['format'] ) {
			$list = array_keys( $list );
		}
		$format_args = [
			'format' => $assoc_args['format'],
			'fields' => $assoc_args['fields'],
		];
		$formatter   = new \WP_CLI\Formatter( $format_args );
		$formatter->display_items( $list );
	}

	/**
	 * Runs one update check for all direct dependencies.
	 *
	 * @return array<mixed>|null Null on failure.
	 */
	private function get_outdated_packages() {
		try {
			$outdated = ( new ComposerPhar() )->run_json( [ 'outdated', '--direct', '--format=json' ], dirname( $this->get_composer_json_path() ) );
			if ( ! isset( $outdated['installed'] ) || ! is_array( $outdated['installed'] ) ) {
				throw new Exception( 'Failed to check package updates: invalid Composer outdated response.' );
			}
			return $outdated;
		} catch ( Exception $e ) {
			WP_CLI::warning( $e->getMessage() );
			return null;
		}
	}

	/**
	 * Gets a package by its shortened identifier.
	 *
	 * A shortened identifier has the form `<vendor>/<package>`.
	 *
	 * This method first checks the deprecated package index, for BC reasons,
	 * and then falls back to the corresponding GitHub URL.
	 *
	 * @param string $package_name Name of the package to get.
	 * @param bool   $insecure     Optional. Whether to insecurely retry downloads that failed TLS handshake. Defaults
	 *                             to false.
	 * @return string|false Package name or git URL, or false if not found.
	 */
	private function get_package_by_shortened_identifier( $package_name, $insecure = false ) {
		// Check the package index first, so we don't break existing behavior.
		$lc_package_name = strtolower( $package_name ); // For BC check.
		foreach ( $this->get_community_packages( $insecure ) as $package ) {
			if ( $package_name === $package['name'] ) {
				return $package['name'];
			}
			// For BC allow getting by lowercase name.
			if ( strtolower( $package['name'] ) === $lc_package_name ) {
				return $package['name'];
			}
		}

		$options = [ 'insecure' => $insecure ];

		// Check if the package exists on Packagist.
		$url      = "https://repo.packagist.org/p2/{$package_name}.json";
		$response = Utils\http_request( 'GET', $url, null, [], $options );
		if ( 20 === (int) substr( (string) $response->status_code, 0, 2 ) ) {
			return $package_name;
		}

		// Fall back to GitHub URL if we had no match yet.
		$url          = "https://github.com/{$package_name}.git";
		$github_token = getenv( 'GITHUB_TOKEN' ); // Use GITHUB_TOKEN if available to avoid authorization failures or rate-limiting.
		$headers      = $github_token ? [ 'Authorization' => 'token ' . $github_token ] : [];
		$response     = Utils\http_request( 'GET', $url, null /*data*/, $headers, $options );
		if ( 20 === (int) substr( (string) $response->status_code, 0, 2 ) ) {
			return $url;
		}

		// Fall back to GitLab URL if we had no match yet.
		$url          = "https://gitlab.com/{$package_name}.git";
		$gitlab_token = getenv( 'GITLAB_TOKEN' ); // Use GITLAB_TOKEN if available to avoid authorization failures or rate-limiting.
		$headers      = $gitlab_token ? [ 'PRIVATE-TOKEN' => $gitlab_token ] : [];
		$response     = Utils\http_request( 'GET', $url, null /*data*/, $headers, $options );
		if ( 20 === (int) substr( (string) $response->status_code, 0, 2 ) ) {
			return $url;
		}

		return false;
	}

	/**
	 * Gets the installed community packages.
	 *
	 * @return list<array{name: string, description: string, authors: string, version: string, full_version: string, source_reference: string}>
	 */
	private function get_installed_packages() {
		$path     = $this->get_composer_json_path();
		$existing = json_decode( (string) file_get_contents( $path ), true );
		if ( ! is_array( $existing ) ) {
			WP_CLI::error( 'Failed to get composer instance: Parse error in ' . $path . ': ' . json_last_error_msg() );
		}

		$installed_package_keys = ! empty( $existing['require'] ) && is_array( $existing['require'] ) ? array_map( 'strval', array_keys( $existing['require'] ) ) : [];
		if ( empty( $installed_package_keys ) ) {
			return [];
		}
		// For use by legacy incorrect name check.
		$lc_installed_package_keys = array_map( 'strtolower', $installed_package_keys );
		$installed_packages        = [];
		foreach ( InstalledPackages::read( dirname( $path ) . '/vendor/composer/installed.json' ) as $package ) {
			$idx = array_search( strtolower( $package['name'] ), $lc_installed_package_keys, true );
			// Use pretty name as it's case sensitive and what's in composer.json (or at least should be).
			if ( in_array( $package['name'], $installed_package_keys, true ) ) {
				$installed_packages[] = $package;
			} elseif ( false !== $idx ) { // Legacy incorrect name check.
				$installed_packages[] = $package;
			}
		}
		return $installed_packages;
	}

	/**
	 * Gets an installed package by its name.
	 *
	 * @param string $package_name Package name to look up.
	 * @return array{name: string, description: string, authors: string, version: string, full_version: string, source_reference: string}|false
	 */
	private function get_installed_package_by_name( $package_name ) {
		foreach ( $this->get_installed_packages() as $package ) {
			if ( $package_name === $package['name'] ) {
				return $package;
			}
			// Also check non-pretty (lowercase) name in case of legacy incorrect name.
			if ( strtolower( $package['name'] ) === $package_name ) {
				return $package;
			}
		}
		return false;
	}

	/**
	 * Gets the name of the package from the composer.json in a directory path
	 *
	 * @param string $dir_package
	 * @return array{0: string, 1: string} Two-element array containing package name and version.
	 */
	private static function get_package_name_and_version_from_dir_package( $dir_package ) {
		$composer_file = Path::normalize( $dir_package . '/composer.json' );
		if ( ! file_exists( $composer_file ) ) {
			WP_CLI::error( sprintf( "Invalid package: composer.json file '%s' not found.", $composer_file ) );
		}
		$composer_data = json_decode( (string) file_get_contents( $composer_file ), true );
		if ( ! is_array( $composer_data ) ) {
			WP_CLI::error( sprintf( "Invalid package: failed to parse composer.json file '%s' as json.", $composer_file ) );
		}
		if ( empty( $composer_data['name'] ) || ! is_string( $composer_data['name'] ) ) {
			WP_CLI::error( sprintf( "Invalid package: no name in composer.json file '%s'.", $composer_file ) );
		}
		$package_name = $composer_data['name'];
		$naming_error = InstalledPackages::has_naming_error( $package_name );
		if ( null !== $naming_error ) {
			WP_CLI::error( sprintf( "Invalid package name '%s': %s", $package_name, $naming_error ) );
		}
		$version = self::DEFAULT_DEV_BRANCH_CONSTRAINTS;
		if ( ! empty( $composer_data['version'] ) && is_string( $composer_data['version'] ) ) {
			$version = $composer_data['version'];
		}
		return [ $package_name, $version ];
	}

	/**
	 * Checks whether a path is inside (or equal to) a given parent directory.
	 *
	 * Resolves '.' and '..' segments without touching the filesystem so it
	 * works even when the paths do not exist yet. Uses a case-insensitive
	 * comparison on Windows where the filesystem is case-insensitive.
	 *
	 * @param string $path Path to test.
	 * @param string $parent_dir Parent directory to test against.
	 * @return bool True when $path is inside $parent_dir.
	 */
	private static function is_child_path( $path, $parent_dir ) {
		$normalized_path   = self::resolve_dot_segments( rtrim( str_replace( '\\', '/', $path ), '/' ) ) . '/';
		$normalized_parent = self::resolve_dot_segments( rtrim( str_replace( '\\', '/', $parent_dir ), '/' ) ) . '/';
		if ( DIRECTORY_SEPARATOR === '\\' ) {
			return 0 === stripos( $normalized_path, $normalized_parent );
		}
		return 0 === strpos( $normalized_path, $normalized_parent );
	}

	/**
	 * Resolves '.' and '..' segments in a path without touching the filesystem.
	 *
	 * @param string $path Forward-slash path to resolve.
	 * @return string Resolved path.
	 */
	private static function resolve_dot_segments( $path ) {
		$is_absolute = isset( $path[0] ) && '/' === $path[0];
		$result      = [];
		foreach ( explode( '/', $path ) as $part ) {
			if ( '..' === $part ) {
				array_pop( $result );
			} elseif ( '.' !== $part && '' !== $part ) {
				$result[] = $part;
			}
		}
		$resolved = implode( '/', $result );
		return $is_absolute ? '/' . $resolved : $resolved;
	}

	/**
	 * Gets the absolute path to the WP-CLI packages composer.json.
	 *
	 * @return string
	 */
	private function get_composer_json_path() {
		static $composer_path;

		if ( null === $composer_path || getenv( 'WP_CLI_TEST_PACKAGE_GET_COMPOSER_JSON_PATH' ) ) {

			$packages_dir  = WP_CLI::get_runner()->get_packages_dir_path();
			$composer_path = rtrim( $packages_dir, '/\\' ) . DIRECTORY_SEPARATOR . 'composer.json';

			// `composer.json` and its directory might need to be created
			if ( ! file_exists( $composer_path ) ) {
				$composer_path = $this->create_default_composer_json( $composer_path );
			}
		}

		return $composer_path;
	}

	/**
	 * Gets the WP-CLI version for composer.json
	 *
	 * @return string
	 */
	private static function get_wp_cli_version_composer() {
		preg_match( '#^[0-9\.]+(-(alpha|beta)[^-]{0,})?#', WP_CLI_VERSION, $matches );
		$version = isset( $matches[0] ) ? $matches[0] : '';
		return $version;
	}

	/**
	 * Returns bundled WP-CLI command packages present in the running WP-CLI installation.
	 *
	 * @return array<string, string> Map of lowercase package name to Composer version.
	 */
	private static function get_bundled_packages() {
		$vendor_dir = defined( 'WP_CLI_VENDOR_DIR' ) ? WP_CLI_VENDOR_DIR : '';

		return InstalledPackages::bundled( $vendor_dir );
	}

	/**
	 * Syncs the root package name, WP-CLI version, and bundled command `replace` map
	 * in `~/.wp-cli/packages/composer.json`.
	 *
	 * Packages already listed in `require` are excluded from `replace` so existing
	 * installations do not fail with a Composer self-conflict.
	 *
	 * @param JsonManipulator       $json_manipulator  Manipulator for packages composer.json.
	 * @param array<int, string>    $required_packages Package names present in `require`.
	 * @param array<string, string> $bundled_packages  Bundled WP-CLI command packages.
	 * @return void
	 */
	private function sync_root_metadata( JsonManipulator $json_manipulator, array $required_packages, array $bundled_packages ) {
		$json_manipulator->addMainKey( 'name', 'wp-cli/wp-cli' );
		$json_manipulator->addMainKey( 'version', self::get_wp_cli_version_composer() );

		$required_lookup = array_flip( array_map( 'strtolower', $required_packages ) );
		$replace         = array_diff_key( $bundled_packages, $required_lookup );

		if ( ! empty( $replace ) ) {
			$json_manipulator->addMainKey( 'replace', $replace );
		} else {
			$json_manipulator->removeMainKey( 'replace' );
		}
	}

	/**
	 * Creates a default WP-CLI packages composer.json.
	 *
	 * @param string $composer_path Where the composer.json should be created
	 * @return string Returns the absolute path of the newly created default WP-CLI packages composer.json.
	 */
	private function create_default_composer_json( $composer_path ) {

		$composer_dir = pathinfo( $composer_path, PATHINFO_DIRNAME );
		if ( ! is_dir( $composer_dir ) ) {
			if ( ! @mkdir( $composer_dir, 0755, true ) ) { // @codingStandardsIgnoreLine
				$error = error_get_last();
				WP_CLI::error( sprintf( "Composer directory '%s' for packages couldn't be created: %s", $composer_dir, $error['message'] ?? '' ) );
			}
		}

		// No realpath() here to preserve short names on Windows if applicable.

		$composer_path = Path::trailingslashit( $composer_dir ) . Path::basename( $composer_path );

		$repositories = (object) [
			'wp-cli' => (object) $this->composer_type_package,
		];

		$options = [
			'name'              => 'wp-cli/wp-cli',
			'description'       => 'Installed community packages used by WP-CLI',
			'version'           => self::get_wp_cli_version_composer(),
			'authors'           => [ (object) $this->author_data ],
			'homepage'          => self::PACKAGE_INDEX_URL,
			'require'           => new stdClass(),
			'require-dev'       => new stdClass(),
			'minimum-stability' => 'dev',
			'prefer-stable'     => true,
			'license'           => 'MIT',
			'repositories'      => $repositories,
		];

		try {
			if ( false === file_put_contents( $composer_path, json_encode( $options, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" ) ) {
				throw new Exception( "Failed to write {$composer_path}." );
			}
		} catch ( Exception $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		return $composer_path;
	}

	/**
	 * Checks whether a given package is a git repository.
	 *
	 * @param string $package Package name to check.
	 *
	 * @return bool Whether the package is a git repository.
	 */
	private function is_git_repository( $package ) {
		return '.git' === strtolower( substr( $package, -4, 4 ) );
	}

	/**
	 * Appends the .git suffix to GitHub or GitLab URLs that are missing it.
	 *
	 * @param string $package_name Package name or URL to normalize.
	 * @return string Normalized package name or URL.
	 */
	private function maybe_add_git_suffix( $package_name ) {
		// Strip trailing slashes from GitHub/GitLab URLs, preserving any :version suffix.
		$package_name = (string) preg_replace( '#^((?:https?://(?:github|gitlab)\.com/|git@(?:github|gitlab)\.com:)[^:]*?)/+(:.*)?$#i', '$1$2', $package_name );
		// Already has .git suffix (possibly followed by :version).
		if ( preg_match( '#\.git(?::[^:]+)?$#i', $package_name ) ) {
			return $package_name;
		}
		// Skip if it looks like a zip file.
		if ( preg_match( '#\.zip$#i', $package_name ) ) {
			return $package_name;
		}
		// Append .git for GitHub/GitLab HTTPS or SSH URLs, preserving any :version suffix.
		// Pattern: (https?://github.com/<user>/<repo>[...subgroups...] or git@github.com:<user>/<repo>[...subgroups...])(:version)?
		if ( preg_match( '#^((?:https?://(?:github|gitlab)\.com/|git@(?:github|gitlab)\.com:)[^/:]+(?:/[^/:]+)*)(:.*)?$#i', $package_name, $matches ) ) {
			return $matches[1] . '.git' . ( $matches[2] ?? '' );
		}
		return $package_name;
	}

	/**
	 * Checks that `$package_name` matches the name in composer.json at Github.com, and return corrected value if not.
	 *
	 * @param string $package_name Package name to check.
	 * @param string $version      Optional. Package version. Defaults to empty string.
	 * @param bool   $insecure     Optional. Whether to insecurely retry downloads that failed TLS handshake. Defaults
	 *                             to false.
	 * @return string Package name.
	 */
	private function check_github_package_name( $package_name, $version = '', $insecure = false ) {
		$github_token = getenv( 'GITHUB_TOKEN' ); // Use GITHUB_TOKEN if available to avoid authorization failures or rate-limiting.
		$headers      = $github_token ? [ 'Authorization' => 'token ' . $github_token ] : [];
		$options      = [ 'insecure' => $insecure ];

		// Generate raw git URL of composer.json file.
		$raw_content_url = "https://raw.githubusercontent.com/{$package_name}/{$this->get_raw_git_version( $version )}/composer.json";

		$response = Utils\http_request( 'GET', $raw_content_url, null /*data*/, $headers, $options );
		if ( 20 !== (int) substr( (string) $response->status_code, 0, 2 ) ) {
			// Could not get composer.json. Possibly private so warn and return best guess from input (always xxx/xxx).
			WP_CLI::warning(
				sprintf(
					"Couldn't download composer.json file from '%s' (HTTP code %d). Presuming package name is '%s'.",
					$raw_content_url,
					(int) $response->status_code,
					$package_name
				)
			);
			return $package_name;
		}

		// Convert composer.json JSON to Array.
		$composer_content_as_array = json_decode( $response->body, true );
		if ( ! is_array( $composer_content_as_array ) ) {
			WP_CLI::error( sprintf( "Failed to parse '%s' as json.", $raw_content_url ) );
		}
		if ( empty( $composer_content_as_array['name'] ) || ! is_string( $composer_content_as_array['name'] ) ) {
			WP_CLI::error( sprintf( "Invalid package: no name in composer.json file '%s'.", $raw_content_url ) );
		}

		// Package name in composer.json that is hosted on GitHub.
		$package_name_on_repo = $composer_content_as_array['name'];

		// If package name and repository name are not identical, then fix it.
		if ( $package_name !== $package_name_on_repo ) {
			WP_CLI::warning( sprintf( "Package name mismatch...Updating from git name '%s' to composer.json name '%s'.", $package_name, $package_name_on_repo ) );
			$package_name = $package_name_on_repo;
		}

		return $package_name;
	}

	/**
	 * Checks that `$package_name` matches the name in composer.json at the corresponding upstream repository, and return corrected value if not.
	 *
	 * @param string $package_name Package name to check.
	 * @param string $url          URL to fetch the package from.
	 * @param string $version      Optional. Package version. Defaults to empty string.
	 * @param bool   $insecure     Optional. Whether to insecurely retry downloads that failed TLS handshake. Defaults
	 *                             to false.
	 * @return string Package name.
	 */
	private function check_git_package_name( $package_name, $url = '', $version = '', $insecure = false ) {
		if ( '' !== $url ) {
			$project_name = null;
			$matches      = [];

			// Check SCP-style SSH URLs before parse_url(), which treats a numeric group (e.g. git@gitlab.com:1234/repo.git) as a port.
			if ( 0 === stripos( $url, 'git@gitlab.com:' ) ) {
				$project_name = 1 === preg_match( '#^git@gitlab\.com:(.+)\.git$#iD', $url, $matches )
					? ltrim( $matches[1], '/' )
					: '';
			} elseif ( 'gitlab.com' === strtolower( (string) Utils\parse_url( $url, PHP_URL_HOST ) ) ) {
				$path         = ltrim( (string) Utils\parse_url( $url, PHP_URL_PATH ), '/' );
				$project_name = 1 === preg_match( '#^(.+)\.git$#iD', $path, $matches )
					? $matches[1]
					: '';
			}

			if ( null !== $project_name ) {
				if ( '' === $project_name || 1 !== preg_match( '#^[^:/]+(?:/[^:/]+)+$#D', $project_name ) ) {
					WP_CLI::error( "Couldn't parse package name from expected path '<name>/<package>'." );
				}

				return $this->check_gitlab_package_name( $project_name, $version, $insecure );
			}
		}

		return $this->check_github_package_name( $package_name, $version, $insecure );
	}

	/**
	 * Checks that `$package_name` matches the name in composer.json at GitLab.com, and return corrected value if not.
	 *
	 * @param string $project_name Package name to check.
	 * @param string $version      Optional. Package version. Defaults to empty string.
	 * @param bool   $insecure     Optional. Whether to insecurely retry downloads that failed TLS handshake. Defaults
	 *                             to false.
	 * @return string Package name.
	 */
	private function check_gitlab_package_name( $project_name, $version = '', $insecure = false ) {
		$options = [ 'insecure' => $insecure ];
		// Generate raw git URL of composer.json file.
		$raw_content_public_url  = 'https://gitlab.com/' . $project_name . '/-/raw/' . $this->get_raw_git_version( $version ) . '/composer.json';
		$raw_content_private_url = 'https://gitlab.com/api/v4/projects/' . rawurlencode( $project_name ) . '/repository/files/composer.json/raw?ref=' . $this->get_raw_git_version( $version );

		$matches = [];
		preg_match( '#([^:\/]+\/[^\/]+$)#', $project_name, $matches );
		$package_name = $matches[1] ?? $project_name;

		$gitlab_token = getenv( 'GITLAB_TOKEN' ); // Use GITLAB_TOKEN if available to avoid authorization failures or rate-limiting.
		$response     = Utils\http_request( 'GET', $raw_content_public_url, null /*data*/, [], $options );
		if ( ! $gitlab_token && ( $response->status_code < 200 || $response->status_code >= 300 ) ) {
			// Could not get composer.json. Possibly private so warn and return best guess from input (always xxx/xxx).
			WP_CLI::warning( sprintf( "Couldn't download composer.json file from '%s' (HTTP code %d). Presuming package name is '%s'.", $raw_content_public_url, (int) $response->status_code, $package_name ) );
			return $package_name;
		}

		if ( 0 === strpos( $response->headers['content-type'] ?? '', 'text/html' ) ) {
			$headers  = $gitlab_token ? [ 'PRIVATE-TOKEN' => $gitlab_token ] : [];
			$response = Utils\http_request( 'GET', $raw_content_private_url, null /*data*/, $headers, $options );

			if ( $response->status_code < 200 || $response->status_code >= 300 ) {
				// Could not get composer.json. Possibly private so warn and return best guess from input (always xxx/xxx).
				WP_CLI::warning( sprintf( "Couldn't download composer.json file from '%s' (HTTP code %d). Presuming package name is '%s'.", $raw_content_private_url, (int) $response->status_code, $package_name ) );
				return $package_name;
			}
		}

		// Convert composer.json JSON to Array.
		$composer_content_as_array = json_decode( $response->body, true );
		if ( ! is_array( $composer_content_as_array ) ) {
			WP_CLI::error( sprintf( "Failed to parse '%s' as json.", $response->url ) );
		}
		if ( empty( $composer_content_as_array['name'] ) || ! is_string( $composer_content_as_array['name'] ) ) {
			WP_CLI::error( sprintf( "Invalid package: no name in composer.json file '%s'.", $response->url ) );
		}

		// Package name in composer.json that is hosted on Gitlab.
		$package_name_on_repo = $composer_content_as_array['name'];

		// If package name and repository name are not identical, then fix it.
		if ( $package_name !== $package_name_on_repo ) {
			WP_CLI::warning( sprintf( "Package name mismatch...Updating from git name '%s' to composer.json name '%s'.", $package_name, $package_name_on_repo ) );
			$package_name = $package_name_on_repo;
		}
		return $package_name;
	}

	/**
	 * Get the version to use for raw GitHub request. Very basic.
	 *
	 * @param string $version Package version.
	 * @return string Version to use for GitHub request.
	 */
	private function get_raw_git_version( $version ) {
		if ( '' === $version ) {
			return 'master';
		}

		// If Composer hash given then just use whatever's after it.
		$hash_pos = strpos( $version, '#' );
		if ( false !== $hash_pos ) {
			return substr( $version, $hash_pos + 1 );
		}

		// Strip any Composer 'dev-' prefix.
		if ( 0 === strncmp( $version, 'dev-', 4 ) ) {
			$version = substr( $version, 4 );
		}

		// Ignore/strip any relative suffixes.
		return str_replace( [ '^', '~' ], '', $version );
	}

	/**
	 * Resolves '@stable' version to an actual version constraint.
	 *
	 * @param string $package_name Name of the repository.
	 * @param bool   $insecure     Whether to retry downloads without certificate validation if TLS handshake fails.
	 *
	 * @return string Version constraint.
	 */
	private function resolve_stable_version( $package_name, $insecure ) {
		$tag = $this->get_github_latest_release_tag( $package_name, $insecure );
		return $this->guess_version_constraint_from_tag( $tag );
	}

	/**
	 * Gets the release tag for the latest stable release of a GitHub repository.
	 *
	 * If there is no release, falls back to the default branch prefixed with 'dev-'.
	 *
	 * @param string $package_name Name of the repository.
	 * @param bool   $insecure     Whether to retry downloads without certificate validation if TLS handshake fails.
	 *
	 * @return string Release tag or 'dev-{default_branch}' if no release exists.
	 */
	private function get_github_latest_release_tag( $package_name, $insecure ) {
		$url      = "https://api.github.com/repos/{$package_name}/releases/latest";
		$options  = [ 'insecure' => $insecure ];
		$response = Utils\http_request( 'GET', $url, null, [], $options );

		// Check for successful response and valid JSON
		$package_data = json_decode( $response->body );

		if ( 20 !== (int) substr( (string) $response->status_code, 0, 2 )
			|| JSON_ERROR_NONE !== json_last_error()
			|| ! is_object( $package_data )
			|| ! isset( $package_data->tag_name )
			|| ! is_string( $package_data->tag_name ) ) {

			$default_branch = $this->get_github_default_branch( $package_name, $insecure );
			WP_CLI::warning( "Could not guess stable version from GitHub repository, falling back to {$default_branch} branch" );
			return "dev-{$default_branch}";
		}

		$tag = $package_data->tag_name;
		WP_CLI::debug( "Extracted latest stable release tag: {$tag}", 'packages' );

		return $tag;
	}

	/**
	 * Guesses the version constraint from a release tag.
	 *
	 * @param string $tag Release tag to guess the version constraint from.
	 *
	 * @return string Version constraint.
	 */
	private function guess_version_constraint_from_tag( $tag ) {
		$matches = [];
		if ( 1 !== preg_match( '/(?:version|v)\s*((?:[0-9]+\.?)+)(?:-.*)/i', $tag, $matches ) ) {
			return $tag;
		}

		$constraint = "^{$matches[1]}";
		WP_CLI::debug( "Guessing version constraint to use: {$constraint}", 'packages' );

		return $constraint;
	}

	/**
	 * Sets `COMPOSER_AUTH` environment variable (which Composer merges into the config setup when it starts) depending on available environment variables.
	 * Avoids authorization failures when accessing various sites.
	 *
	 * @return void
	 */
	private function set_composer_auth_env_var() {
		$changed       = false;
		$composer_auth = getenv( 'COMPOSER_AUTH' );
		if ( false !== $composer_auth ) {
			$composer_auth = json_decode( $composer_auth, true /*assoc*/ );
		}
		if ( empty( $composer_auth ) || ! is_array( $composer_auth ) ) {
			$composer_auth = [];
		}

		// GitHub OAuth token.
		$github_token = getenv( 'GITHUB_TOKEN' );
		if ( ! isset( $composer_auth['github-oauth'] ) && is_string( $github_token ) && '' !== $github_token ) {
			$composer_auth['github-oauth'] = [ 'github.com' => $github_token ];
			$changed                       = true;
		}

		// GitLab OAuth token.
		$gitlab_oauth_token = getenv( 'GITLAB_OAUTH_TOKEN' );
		if ( ! isset( $composer_auth['gitlab-oauth'] ) && is_string( $gitlab_oauth_token ) && '' !== $gitlab_oauth_token ) {
			$composer_auth['gitlab-oauth'] = [ 'gitlab.com' => $gitlab_oauth_token ];
			$changed                       = true;
		}

		// GitLab personal access token.
		$gitlab_token = getenv( 'GITLAB_TOKEN' );
		if ( ! isset( $composer_auth['gitlab-token'] ) && is_string( $gitlab_token ) && '' !== $gitlab_token ) {
			$composer_auth['gitlab-token'] = [ 'gitlab.com' => $gitlab_token ];
			$changed                       = true;
		}

		// Bitbucket OAuth consumer.
		$bitbucket_key    = getenv( 'BITBUCKET_CONSUMER_KEY' );
		$bitbucket_secret = getenv( 'BITBUCKET_CONSUMER_SECRET' );
		if ( ! isset( $composer_auth['bitbucket-oauth'] )
			&& is_string( $bitbucket_key ) && '' !== $bitbucket_key
			&& is_string( $bitbucket_secret ) && '' !== $bitbucket_secret
		) {
			$composer_auth['bitbucket-oauth'] = [
				'bitbucket.org' => [
					'consumer-key'    => $bitbucket_key,
					'consumer-secret' => $bitbucket_secret,
				],
			];
			$changed                          = true;
		}

		// HTTP Basic Authentication.
		$http_basic_auth = getenv( 'HTTP_BASIC_AUTH' );
		if ( ! isset( $composer_auth['http-basic'] ) && is_string( $http_basic_auth ) && '' !== $http_basic_auth ) {
			$http_basic_auth_decoded = json_decode( $http_basic_auth, true /*assoc*/ );
			if ( is_array( $http_basic_auth_decoded ) ) {
				$composer_auth['http-basic'] = $http_basic_auth_decoded;
				$changed                     = true;
			}
		}

		if ( $changed ) {
			putenv( 'COMPOSER_AUTH=' . json_encode( $composer_auth ) );
		}
	}

	/**
	 * Reads the WP-CLI packages composer.json, checking validity and returning array containing its path, contents, and decoded contents.
	 *
	 * @return array{0: string, 1: string, 2: array<mixed>} Indexed array containing the path, the contents, and the decoded contents of the WP-CLI packages composer.json.
	 */
	private function get_composer_json_path_backup_decoded() {
		$json_path       = $this->get_composer_json_path();
		$composer_backup = file_get_contents( $json_path );
		if ( false === $composer_backup ) {
			$error = error_get_last();
			WP_CLI::error( sprintf( "Failed to read '%s': %s", $json_path, $error['message'] ?? '' ) );
		}
		try {
			$composer_backup_decoded = json_decode( $composer_backup, true );
			if ( ! is_array( $composer_backup_decoded ) ) {
				throw new Exception( "Parse error in {$json_path}: " . json_last_error_msg() );
			}
		} catch ( Exception $e ) {
			WP_CLI::error( sprintf( "Failed to parse '%s' as json: %s", $json_path, $e->getMessage() ) );
		}

		return [ $json_path, $composer_backup, $composer_backup_decoded ];
	}

	/**
	 * Registers a PHP shutdown function to revert composer.json unless
	 * referenced `$revert` flag is false.
	 *
	 * @param string $json_path       Path to composer.json.
	 * @param string $composer_backup Original contents of composer.json.
	 * @param bool   &$revert         Flags whether to revert or not.
	 * @return void
	 */
	private function register_revert_shutdown_function( $json_path, $composer_backup, &$revert ) {
		// Allocate all needed memory beforehand as much as possible.
		$revert_msg      = "Reverted composer.json.\n";
		$revert_fail_msg = "Failed to revert composer.json.\n";
		$memory_msg      = "WP-CLI ran out of memory. Please see https://bit.ly/wpclimem for further help.\n";
		$memory_string   = 'Allowed memory size of';

		register_shutdown_function(
			static function () use (
				$json_path,
				$composer_backup,
				&$revert,
				$revert_msg,
				$revert_fail_msg,
				$memory_msg,
				$memory_string
			) {
				if ( $revert ) {
					if ( false !== file_put_contents( $json_path, $composer_backup ) ) {
						fwrite( STDERR, $revert_msg );
					} else {
						fwrite( STDERR, $revert_fail_msg );
					}
				}

				$error_array = error_get_last();
				if ( is_array( $error_array ) && false !== strpos( $error_array['message'], $memory_string ) ) {
					fwrite( STDERR, $memory_msg );
				}
			}
		);
	}

	/**
	 * Try to retrieve default branch via GitHub API.
	 *
	 * @param string $package_name GitHub package name to retrieve the default branch from.
	 * @param bool   $insecure     Optional. Whether to insecurely retry downloads that failed TLS handshake. Defaults
	 *                             to false.
	 * @return string Default branch, or 'master' if it could not be retrieved.
	 */
	private function get_github_default_branch( $package_name, $insecure = false ) {
		$github_token = getenv( 'GITHUB_TOKEN' ); // Use GITHUB_TOKEN if available to avoid authorization failures or rate-limiting.
		$headers      = $github_token ? [ 'Authorization' => 'token ' . $github_token ] : [];
		$options      = [ 'insecure' => $insecure ];

		$matches = [];
		if ( preg_match( '#^(?:https?://github\.com/|git@github\.com:)(?<repo_name>.*?)\.git$#i', $package_name, $matches ) ) {
			$package_name = $matches['repo_name'];
		}

		$github_api_repo_url = "https://api.github.com/repos/{$package_name}";
		$response            = Utils\http_request( 'GET', $github_api_repo_url, null /*data*/, $headers, $options );
		if ( 20 !== (int) substr( (string) $response->status_code, 0, 2 ) ) {
			WP_CLI::warning(
				sprintf(
					"Couldn't fetch default branch for package '%s' (HTTP code %d). Presuming default branch is 'master'.",
					$package_name,
					(int) $response->status_code
				)
			);
			return 'master';
		}

		$package_data = json_decode( $response->body );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			WP_CLI::warning(
				sprintf(
					"Couldn't fetch default branch for package '%s' (failed to decode JSON response). Presuming default branch is 'master'.",
					$package_name
				)
			);
			return 'master';
		}

		$default_branch = is_object( $package_data ) && isset( $package_data->default_branch ) ? $package_data->default_branch : null;

		if ( ! is_string( $default_branch ) || empty( $default_branch ) ) {
			WP_CLI::warning(
				sprintf(
					"Couldn't fetch default branch for package '%s'. Presuming default branch is 'master'.",
					$package_name
				)
			);
			return 'master';
		}

		WP_CLI::debug( "Detected package default branch: {$default_branch}", 'packages' );

		return $default_branch;
	}

	/**
	 * Sets environment variables to enable non-interactive mode.
	 *
	 * This prevents Git from prompting for credentials (e.g., SSH passwords),
	 * which is useful for scripting and automation.
	 *
	 * Note: This uses putenv() which affects the entire PHP process, including
	 * any Git operations spawned by Composer. This is intentional to ensure
	 * non-interactive behavior propagates to all child processes.
	 *
	 * @return void
	 */
	private function set_non_interactive_mode() {
		// Prevent Git from prompting for credentials
		putenv( 'GIT_TERMINAL_PROMPT=0' );
		// Prevent SSH from prompting for passwords
		putenv( 'GIT_SSH_COMMAND=ssh -o BatchMode=yes' );
	}
}
