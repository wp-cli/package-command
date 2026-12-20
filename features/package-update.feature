Feature: Update WP-CLI packages

  Background:
    When I run `wp package path`
    Then save STDOUT as {PACKAGE_PATH}

  Scenario: Updating WP-CLI packages runs successfully
    Given an empty directory

    When I run `wp package install danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """
    And STDERR should be empty

    When I run `wp package update`
    Then STDOUT should contain:
      """
      Using Composer to update packages...
      """
    And STDOUT should contain:
      """
      Packages updated.
      """
    And STDERR should be empty

  Scenario: Update a package with an update available
    Given an empty directory

    When I run `wp package install wp-cli-test/updateable-package:v3.0.0`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/updateable-package (v3.0.0)
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `cat {PACKAGE_PATH}/composer.json`
    Then STDOUT should contain:
      """
      "wp-cli-test/updateable-package": "v3.0.0"
      """

    When I run `wp help updateable-package v3`
    Then STDOUT should contain:
      """
      wp updateable-package v3
      """

    When I run `wp package update`
    Then STDOUT should match /Nothing to install(?: or update|, update or remove)/
    And STDOUT should contain:
      """
      Success: Packages updated.
      """

    When I run `wp package list --fields=name,update`
    Then STDOUT should be a table containing rows:
      | name                           | update    |
      | wp-cli-test/updateable-package | available |

    When I run `wp eval "file_put_contents( '{PACKAGE_PATH}composer.json', str_replace( 'v3.0.0', '>=3.0.0', file_get_contents( '{PACKAGE_PATH}composer.json' ) ) );" --skip-wordpress`
    Then the return code should be 0

    When I run `cat {PACKAGE_PATH}/composer.json`
    Then STDOUT should contain:
      """
      "wp-cli-test/updateable-package": ">=3.0.0"
      """

    When I run `wp package list --fields=name,update`
    Then STDOUT should be a table containing rows:
      | name                           | update     |
      | wp-cli-test/updateable-package | available  |

    When I run `wp package update`
    Then STDOUT should contain:
      """
      Writing lock file
      """
    And STDOUT should contain:
      """
      Success: Packages updated.
      """
    And STDOUT should not match /Nothing to install(?: or update|, update or remove)/

    When I run `wp package list --fields=name,update`
    Then STDOUT should be a table containing rows:
      | name                           | update  |
      | wp-cli-test/updateable-package | none    |

    When I run `wp package update`
    Then STDOUT should match /Nothing to install(?: or update|, update or remove)/
    And STDOUT should contain:
      """
      Success: Packages updated.
      """

  Scenario: Update a specific package by name
    Given an empty directory

    When I run `wp package install wp-cli-test/updateable-package:v3.0.0`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package install danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp eval "file_put_contents( '{PACKAGE_PATH}composer.json', str_replace( 'v3.0.0', '>=3.0.0', file_get_contents( '{PACKAGE_PATH}composer.json' ) ) );" --skip-wordpress`
    Then the return code should be 0

    When I run `wp package update wp-cli-test/updateable-package`
    Then STDOUT should contain:
      """
      Using Composer to update packages...
      """
    And STDOUT should contain:
      """
      Success: Package updated successfully.
      """

    When I run `wp package list --fields=name,update`
    Then STDOUT should be a table containing rows:
      | name                           | update  |
      | wp-cli-test/updateable-package | none    |

  Scenario: Update a package named more than once counts it once
    Given an empty directory

    When I run `wp package install wp-cli-test/updateable-package:v3.0.0`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp eval "file_put_contents( '{PACKAGE_PATH}composer.json', str_replace( 'v3.0.0', '>=3.0.0', file_get_contents( '{PACKAGE_PATH}composer.json' ) ) );" --skip-wordpress`
    Then the return code should be 0

    When I run `wp package update wp-cli-test/updateable-package wp-cli-test/updateable-package`
    Then STDOUT should contain:
      """
      Success: Package updated successfully.
      """
    And STDOUT should not contain:
      """
      All 2 packages
      """

  Scenario: Update multiple specific packages by name
    Given an empty directory

    When I run `wp package install wp-cli-test/updateable-package:v3.0.0`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package install danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp eval "file_put_contents( '{PACKAGE_PATH}composer.json', str_replace( 'v3.0.0', '>=3.0.0', file_get_contents( '{PACKAGE_PATH}composer.json' ) ) );" --skip-wordpress`
    Then the return code should be 0

    When I run `wp package update wp-cli-test/updateable-package danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Using Composer to update packages...
      """
    And STDOUT should contain:
      """
      Success: Updated 1 of 2 packages.
      """

  Scenario: Update package that is already up to date
    Given an empty directory

    When I run `wp package install danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package update danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Using Composer to update packages...
      """
    And STDOUT should contain:
      """
      Success: Package already at latest version.
      """

    When I run `wp package update danielbachhuber/wp-cli-reset-post-date-command --insecure`
    Then STDOUT should contain:
      """
      Success: Package already at latest version.
      """

  Scenario: Error when trying to update a non-existent package
    Given an empty directory

    When I run `wp package install danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    When I try `wp package update non-existent/package`
    Then STDERR should contain:
      """
      Error: Package 'non-existent/package' is not installed.
      """
    And the return code should be 1

  @github-api
  Scenario: Update packages with --no-interaction completes without prompting
    Given an empty directory

    # Install a real package
    When I run `wp package install danielbachhuber/wp-cli-reset-post-date-command`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    # Update with --no-interaction should complete without hanging
    When I run `wp package update --no-interaction`
    Then STDOUT should contain:
      """
      Packages updated.
      """
    And STDERR should be empty

  Scenario: Updating packages syncs stale wp-cli/wp-cli root version in composer.json
    Given an empty directory
    And a local-v3-pkg/composer.json file:
      """
      {
        "name": "wp-cli-test/local-v3-pkg",
        "type": "wp-cli-package",
        "require": {
          "wp-cli/wp-cli": "^3.0"
        },
        "autoload": {
          "files": [ "command.php" ]
        }
      }
      """
    And a local-v3-pkg/command.php file:
      """
      <?php
      if ( ! class_exists( 'WP_CLI' ) ) {
          return;
      }
      WP_CLI::add_command(
          'local-v3-pkg',
          static function () {
              WP_CLI::success( 'local-v3-pkg ok' );
          }
      );
      """

    When I run `wp package install ./local-v3-pkg`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    # Simulate a composer.json left behind by WP-CLI 2.12.0 before upgrading to 3.x.
    # The PHP is in a file, as cmd.exe on Windows strips the `^` from the regex when passed inline.
    Given a set-stale-version.php file:
      """
      <?php
      $p = WP_CLI::get_runner()->get_packages_dir_path() . 'composer.json';
      file_put_contents( $p, preg_replace( '/"version": "[^"]+"/', '"version": "2.12.0"', file_get_contents( $p ), 1 ) );
      """
    When I run `wp eval-file set-stale-version.php --skip-wordpress`
    Then the {PACKAGE_PATH}composer.json file should contain:
      """
      "version": "2.12.0"
      """

    When I run `wp package update`
    Then STDOUT should contain:
      """
      Success: Packages updated.
      """
    And STDERR should be empty

    When I run `cat {PACKAGE_PATH}composer.json`
    Then STDOUT should not contain:
      """
      "version": "2.12.0"
      """

  Scenario: Updating packages warns and reverts composer.json when a package is incompatible after upgrade
    Given an empty directory
    And a local-v2-only-pkg/composer.json file:
      """
      {
        "name": "wp-cli-test/local-v2-only-pkg",
        "type": "wp-cli-package",
        "require": {
          "wp-cli/wp-cli": "^3.0"
        },
        "autoload": {
          "files": [ "command.php" ]
        }
      }
      """
    And a local-v2-only-pkg/command.php file:
      """
      <?php
      """

    When I run `wp package install ./local-v2-only-pkg`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """

    # Simulate an older 2.x package constraint alongside a stale 2.12.0 root version.
    # The PHP is in a file, as cmd.exe on Windows strips the `^` from the regex when passed inline.
    Given a set-stale-version.php file:
      """
      <?php
      file_put_contents( 'local-v2-only-pkg/composer.json', str_replace( '^3.0', '^2.0', file_get_contents( 'local-v2-only-pkg/composer.json' ) ) );
      $p = WP_CLI::get_runner()->get_packages_dir_path() . 'composer.json';
      file_put_contents( $p, preg_replace( '/"version": "[^"]+"/', '"version": "2.12.0"', file_get_contents( $p ), 1 ) );
      """
    When I run `wp eval-file set-stale-version.php --skip-wordpress`
    Then the local-v2-only-pkg/composer.json file should contain:
      """
      "wp-cli/wp-cli": "^2.0"
      """
    And the {PACKAGE_PATH}composer.json file should contain:
      """
      "version": "2.12.0"
      """

    When I try `wp package update`
    Then the return code should be 1
    And STDERR should contain:
      """
      Warning: Some installed packages may not be compatible with WP-CLI
      """
    And STDERR should contain:
      """
      Reverted composer.json.
      """

    When I run `cat {PACKAGE_PATH}composer.json`
    Then STDOUT should contain:
      """
      "version": "2.12.0"
      """

  Scenario: Installing a package depending on a bundled command does not vendor duplicate bundled commands
    Given an empty directory
    And a local-dep-pkg/composer.json file:
      """
      {
        "name": "wp-cli-test/local-dep-pkg",
        "type": "wp-cli-package",
        "require": {
          "wp-cli/wp-cli": "^3.0",
          "wp-cli/core-command": "^2 || ^3"
        },
        "autoload": {
          "files": [ "command.php" ]
        }
      }
      """
    And a local-dep-pkg/command.php file:
      """
      <?php
      if ( ! class_exists( 'WP_CLI' ) ) {
          return;
      }
      WP_CLI::add_command(
          'local-dep-pkg',
          static function () {
              WP_CLI::success( 'local-dep-pkg ok' );
          }
      );
      """

    When I run `wp package install ./local-dep-pkg`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """
    And STDERR should be empty

    When I run `cat {PACKAGE_PATH}composer.json`
    Then STDOUT should contain:
      """
      "replace":
      """
    And STDOUT should contain:
      """
      "wp-cli/core-command":
      """
    And the {PACKAGE_PATH}vendor/wp-cli/core-command directory should not exist

  Scenario: Installing a package that is already bundled with WP-CLI emits a warning
    Given an empty directory
    And a local-bundled-dup/composer.json file:
      """
      {
        "name": "wp-cli/core-command",
        "type": "wp-cli-package",
        "autoload": {
          "files": [ "command.php" ]
        }
      }
      """
    And a local-bundled-dup/command.php file:
      """
      <?php
      """

    When I try `wp package install ./local-bundled-dup`
    Then STDERR should contain:
      """
      Warning: Package 'wp-cli/core-command' is already bundled with WP-CLI
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
