Feature: Install WP-CLI packages

  Background:
    When I run `wp package path`
    Then save STDOUT as {PACKAGE_PATH}

  Scenario: Install a package with an http package index url in package composer.json
    Given an empty directory
    And a composer.json file:
      """
      {
        "repositories": {
          "test" : {
            "type": "path",
            "url": "./dummy-package/"
          },
          "wp-cli": {
            "type": "composer",
            "url": "http://wp-cli.org/package-index/"
          }
        }
      }
      """
    And a dummy-package/composer.json file:
      """
      {
        "name": "wp-cli/restful",
        "description": "This is a dummy package we will install instead of actually installing the real package. This prevents the test from hanging indefinitely for some reason, even though it passes. The 'name' must match a real package as it is checked against the package index."
      }
      """
    When I run `WP_CLI_PACKAGES_DIR=. wp package install wp-cli/restful`
    Then STDOUT should contain:
      """
      Updating package index repository url...
      """
    And STDOUT should contain:
      """
      Success: Package installed
      """
    And the composer.json file should contain:
      """
      "url": "https://wp-cli.org/package-index/"
      """
    And the composer.json file should not contain:
      """
      "url": "http://wp-cli.org/package-index/"
      """
    And the composer.json file should contain:
      """
      "canonical": false
      """

    When I run `WP_CLI_PACKAGES_DIR=. wp package is-installed wp-cli/restful`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

  Scenario: Install a package updates the package index repository to be non-canonical
    Given an empty directory
    And a composer.json file:
      """
      {
        "repositories": {
          "test" : {
            "type": "path",
            "url": "./dummy-package/"
          },
          "wp-cli": {
            "type": "composer",
            "url": "https://wp-cli.org/package-index/"
          }
        }
      }
      """
    And a dummy-package/composer.json file:
      """
      {
        "name": "wp-cli/restful",
        "description": "This is a dummy package we will install instead of actually installing the real package. This prevents the test from hanging indefinitely for some reason, even though it passes. The 'name' must match a real package as it is checked against the package index."
      }
      """
    When I run `WP_CLI_PACKAGES_DIR=. wp package install wp-cli/restful`
    Then STDOUT should contain:
      """
      Success: Package installed
      """
    And the composer.json file should contain:
      """
      "canonical": false
      """

  Scenario: Install a package with 'wp-cli/wp-cli' as a dependency
    Given a WP install

    When I run `wp package install wp-cli-test/test-command:v0.2.0`
    Then STDOUT should contain:
      """
      Success: Package installed
      """
    And STDOUT should not contain:
      """
      requires wp-cli/wp-cli
      """

    When I run `wp package is-installed wp-cli-test/test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp test-command`
    Then STDOUT should contain:
      """
      Version C.
      """

  # The package requires PHP 7.4
  @require-php-7.4 @github-api
  Scenario: Install a package with a dependency
    Given an empty directory

    When I run `wp package install https://github.com/swissspidy/validate-readme-command.git`
    Then STDOUT should contain:
      """
      Success: Package installed.
      """
    And the {PACKAGE_PATH}/vendor/swissspidy directory should contain:
      """
      validate-readme-command
      """
    And the {PACKAGE_PATH}/vendor/michelf directory should contain:
      """
      php-markdown
      """

    When I run `wp package is-installed swissspidy/validate-readme-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                               |
      | swissspidy/validate-readme-command |
    And STDOUT should not contain:
      """
      michelf
      """

    When I run `wp package uninstall swissspidy/validate-readme-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'swissspidy/validate-readme-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """
    And the {PACKAGE_PATH}/vendor directory should not contain:
      """
      swissspidy
      """

    When I try `wp package is-installed swissspidy/validate-readme-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

  @github-api
  Scenario: Install a package from a Git URL
    Given an empty directory

    When I try `wp package install git@github.com:wp-cli-test/repository-name.git`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: Package name mismatch...Updating from git name 'wp-cli-test/repository-name' to composer.json name 'wp-cli-test/package-name'.
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the {PACKAGE_PATH}composer.json file should contain:
      """
      "wp-cli-test/package-name": "dev-master"
      """

    When I run `wp package is-installed wp-cli-test/package-name`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I try `wp package install git@github.com:wp-cli.git`
    Then STDERR should contain:
      """
      Error: Couldn't parse package name from expected path '<name>/<package>'.
      """

    When I run `wp package install git@github.com:wp-cli/google-sitemap-generator-cli.git`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli (dev-main)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering git@github.com:wp-cli/google-sitemap-generator-cli.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli/google-sitemap-generator-cli`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                                |
      | wp-cli/google-sitemap-generator-cli |

    When I run `wp google-sitemap`
    Then STDOUT should contain:
      """
      usage: wp google-sitemap rebuild
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli/google-sitemap-generator-cli' from
      """
    And STDOUT should contain:
      """
      Removing repository details from
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      "wp-cli/google-sitemap-generator-cli":
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      "url": "git@github.com:wp-cli/google-sitemap-generator-cli.git"
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli/google-sitemap-generator-cli`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli/google-sitemap-generator-cli
      """

  @github-api
  Scenario: Install a package from a Git URL with a version suffix
    Given an empty directory

    When I run `wp package install https://github.com/wp-cli/google-sitemap-generator-cli.git:dev-main`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli (dev-main)
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli/google-sitemap-generator-cli.git as a VCS repository...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Success: Uninstalled package.
      """

  @github-api
  Scenario: Install a package from a Git URL without .git suffix
    Given an empty directory

    When I run `wp package install https://github.com/wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli/google-sitemap-generator-cli.git as a VCS repository...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Success: Uninstalled package.
      """

  @github-api
  Scenario: Install a package from a Git URL without .git suffix but with a version suffix
    Given an empty directory

    When I run `wp package install https://github.com/wp-cli/google-sitemap-generator-cli:dev-main`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli (dev-main)
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli/google-sitemap-generator-cli.git as a VCS repository...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Success: Uninstalled package.
      """

  @github-api
  Scenario: Install a package from a GitHub SSH URL without .git suffix
    Given an empty directory

    When I run `wp package install git@github.com:wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli
      """
    And STDOUT should contain:
      """
      Registering git@github.com:wp-cli/google-sitemap-generator-cli.git as a VCS repository...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Success: Uninstalled package.
      """

  @gitlab-api
  Scenario: Install a package from a GitLab URL without .git suffix and nested groups
    Given an empty directory

    When I try `wp package install https://gitlab.com/wp-cli/wp-cli-test/test-command`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/test-command
      """
    And STDOUT should contain:
      """
      Registering https://gitlab.com/wp-cli/wp-cli-test/test-command.git as a VCS repository...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And STDERR should contain:
      """
      Could not guess stable version from GitHub repository, falling back to master branch
      """

    When I run `wp package uninstall wp-cli-test/test-command`
    Then STDOUT should contain:
      """
      Success: Uninstalled package.
      """

  @github-api
  Scenario: Install a package from a Git URL with mixed-case git name but lowercase composer.json name
    Given an empty directory

    When I try `wp package install https://github.com/CapitalWPCLI/examplecommand.git`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: Package name mismatch...Updating from git name 'CapitalWPCLI/examplecommand' to composer.json name 'capitalwpcli/examplecommand'.
      """
    And STDOUT should contain:
      """
      Installing package capitalwpcli/examplecommand (dev-master)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/CapitalWPCLI/examplecommand.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the {PACKAGE_PATH}composer.json file should contain:
      """
      "capitalwpcli/examplecommand"
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      "CapitalWPCLI/examplecommand"
      """

    When I run `wp package is-installed capitalwpcli/examplecommand`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                        |
      | capitalwpcli/examplecommand |

    When I run `wp hello-world`
    Then STDOUT should contain:
      """
      Success: Hello world.
      """

  @github-api
  Scenario: Install a package from a Git URL with mixed-case git name and the same mixed-case composer.json name
    Given an empty directory

    When I run `wp package install https://github.com/gitlost/TestMixedCaseCommand.git`
    Then STDERR should be empty
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the contents of the {PACKAGE_PATH}composer.json file should match /\"gitlost\/(?:TestMixedCaseCommand|testmixedcasecommand)\"/

    When I run `wp package is-installed gitlost/TestMixedCaseCommand`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                         |
      | gitlost/TestMixedCaseCommand |

    When I run `wp TestMixedCaseCommand`
    Then STDOUT should contain:
      """
      Success: Test Mixed Case Command Name
      """

  @github-api @shortened
  Scenario: Install a package from Git using a shortened package identifier
    Given an empty directory

    When I try `wp package install wp-cli-test/github-test-command`
    Then the return code should be 0
    And STDOUT should contain:
      """
      Installing package wp-cli-test/github-test-command (dev-master)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli-test/github-test-command.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name,version`
    Then STDOUT should be a table containing rows:
      | name                            | version    |
      | wp-cli-test/github-test-command | dev-master |

    When I run `wp test-command`
    Then STDOUT should contain:
      """
      Success: Version E.
      """

    When I run `wp package uninstall wp-cli-test/github-test-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli-test/github-test-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli-test/github-test-command
      """

  @github-api @shortened
  Scenario: Install a package from Git using a shortened package identifier with a version requirement
    Given an empty directory

    When I try `wp package install wp-cli-test/github-test-command:^0`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/github-test-command (^0)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli-test/github-test-command.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name,version`
    Then STDOUT should be a table containing rows:
      | name                            | version |
      | wp-cli-test/github-test-command | v0.2.0  |

    When I run `wp test-command`
    Then STDOUT should contain:
      """
      Success: Version C.
      """

    When I run `wp package uninstall wp-cli-test/github-test-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli-test/github-test-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli-test/github-test-command
      """

  @github-api @shortened
  Scenario: Install a package from Git using a shortened package identifier with a specific version
    Given an empty directory

    # Need to specify actual tag.
    When I try `wp package install wp-cli-test/github-test-command:0.1.0`
    Then STDERR should contain:
      """
      Warning: Couldn't download composer.json file from 'https://raw.githubusercontent.com/wp-cli-test/github-test-command/0.1.0/composer.json' (HTTP code 404).
      """

    When I run `wp package install wp-cli-test/github-test-command:v0.1.0`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/github-test-command (v0.1.0)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli-test/github-test-command.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name,version`
    Then STDOUT should be a table containing rows:
      | name                            | version |
      | wp-cli-test/github-test-command | v0.1.0  |

    When I run `wp test-command`
    Then STDOUT should contain:
      """
      Success: Version A.
      """

    When I run `wp package uninstall wp-cli-test/github-test-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli-test/github-test-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli-test/github-test-command
      """

  @github-api @shortened
  Scenario: Install a package from Git using a shortened package identifier and a specific commit hash
    Given an empty directory

    When I run `wp package install wp-cli-test/github-test-command:dev-master#bcfac95e2193e9f5f8fbd3004fab9d902a5e4de3`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/github-test-command (dev-master#bcfac95e2193e9f5f8fbd3004fab9d902a5e4de3)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli-test/github-test-command.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name,version`
    Then STDOUT should be a table containing rows:
      | name                            | version    |
      | wp-cli-test/github-test-command | dev-master |

    When I run `wp test-command`
    Then STDOUT should contain:
      """
      Success: Version B.
      """

    When I run `wp package uninstall wp-cli-test/github-test-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli-test/github-test-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli-test/github-test-command
      """

  @github-api @shortened
  Scenario: Install a package from Git using a shortened package identifier and a branch
    Given an empty directory

    When I run `wp package install wp-cli-test/github-test-command:dev-custom-branch`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/github-test-command (dev-custom-branch)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/wp-cli-test/github-test-command.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name,version`
    Then STDOUT should be a table containing rows:
      | name                            | version           |
      | wp-cli-test/github-test-command | dev-custom-branch |

    When I run `wp test-command`
    Then STDOUT should contain:
      """
      Success: Version D.
      """

    When I run `wp package uninstall wp-cli-test/github-test-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli-test/github-test-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli-test/github-test-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli-test/github-test-command
      """

  @github-api
  Scenario: Install a package from the wp-cli package index with a mixed-case name
    Given an empty directory

    # Install and uninstall with case-sensitive name
    When I try `wp package install GeekPress/wp-rocket-cli`
    Then STDERR should contain:
      """
      Warning: Package name mismatch...Updating from git name 'GeekPress/wp-rocket-cli' to composer.json name 'wp-media/wp-rocket-cli'.
      """
    And STDOUT should match /Installing package wp-media\/wp-rocket-cli \([^)]+\)/
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the contents of the {PACKAGE_PATH}composer.json file should match /"wp-media\/wp-rocket-cli"/

    When I run `wp package is-installed wp-media/wp-rocket-cli`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                   |
      | wp-media/wp-rocket-cli |

    When I run `wp help rocket`
    Then STDOUT should contain:
      """
      wp rocket
      """

    When I try `wp package uninstall GeekPress/wp-rocket-cli`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-media/wp-rocket-cli' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """
    And STDERR should contain:
      """
      Warning: Package name mismatch...Updating from git name 'GeekPress/wp-rocket-cli' to composer.json name 'wp-media/wp-rocket-cli'.
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      rocket
      """

    When I try `wp package is-installed wp-media/wp-rocket-cli`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    # Install with lowercase name (for BC - no warning) and uninstall with lowercase name (for BC and convenience)
    When I run `wp package install geekpress/wp-rocket-cli`
    Then STDERR should be empty
    And STDOUT should match /Installing package (?:GeekPress|geekpress)\/wp-rocket-cli \(dev-/
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the contents of the {PACKAGE_PATH}composer.json file should match /("?:GeekPress|geekpress)\/wp-rocket-cli"/

    When I run `wp package is-installed geekpress/wp-rocket-cli`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                    |
      | geekpress/wp-rocket-cli |

    When I run `wp help rocket`
    Then STDOUT should contain:
      """
      wp rocket
      """

    When I run `wp package uninstall geekpress/wp-rocket-cli`
    Then STDOUT should contain:
      """
      Removing require statement for package 'geekpress/wp-rocket-cli' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      rocket
      """

    When I try `wp package is-installed geekpress/wp-rocket-cli`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

  @github-api
  Scenario: Install a package with a composer.json that differs between versions
    Given an empty directory

    When I run `wp package install wp-cli-test/version-composer-json-different:v1.0.0`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/version-composer-json-different (v1.0.0)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the {PACKAGE_PATH}/vendor/wp-cli-test/version-composer-json-different/composer.json file should exist
    And the {PACKAGE_PATH}/vendor/wp-cli-test/version-composer-json-different/composer.json file should contain:
      """
      1.0.0
      """
    And the {PACKAGE_PATH}/vendor/wp-cli-test/version-composer-json-different/composer.json file should not contain:
      """
      1.0.1
      """
    And the {PACKAGE_PATH}/vendor/wp-cli/profile-command directory should not exist

    When I run `wp package install wp-cli-test/version-composer-json-different:v1.0.1`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/version-composer-json-different (v1.0.1)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the {PACKAGE_PATH}/vendor/wp-cli-test/version-composer-json-different/composer.json file should exist
    And the {PACKAGE_PATH}/vendor/wp-cli-test/version-composer-json-different/composer.json file should contain:
      """
      1.0.1
      """
    And the {PACKAGE_PATH}/vendor/wp-cli-test/version-composer-json-different/composer.json file should not contain:
      """
      1.0.0
      """
    And the {PACKAGE_PATH}/vendor/wp-cli/profile-command directory should exist

  Scenario: Install a package from a local zip
    Given an empty directory
    And I run `curl -fSsL -o google-sitemap-generator-cli.zip https://github.com/wp-cli/google-sitemap-generator-cli/archive/main.zip`

    When I run `wp package install google-sitemap-generator-cli.zip`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering {PACKAGE_PATH}local/wp-cli-google-sitemap-generator-cli as a path repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli/google-sitemap-generator-cli`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                                |
      | wp-cli/google-sitemap-generator-cli |

    When I run `wp google-sitemap`
    Then STDOUT should contain:
      """
      usage: wp google-sitemap rebuild
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli/google-sitemap-generator-cli' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli/google-sitemap-generator-cli`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli/google-sitemap-generator-cli
      """

  Scenario: Install a package from a remote zip URL
    Given an empty directory
    And a remote-zip-test-command/composer.json file:
      """
      {
        "name": "wp-cli-test/remote-zip-test-command",
        "description": "Dummy package served over HTTP as a ZIP archive for acceptance tests.",
        "type": "wp-cli-package"
      }
      """
    And a create-zip.php file:
      """
      <?php
      $zip = new ZipArchive();
      $zip->open( 'remote-zip-test-command.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE );
      $zip->addFromString( 'remote-zip-test-command/composer.json', file_get_contents( 'remote-zip-test-command/composer.json' ) );
      $zip->close();
      """
    And I run `php create-zip.php`
    And a PHP built-in web server

    When I run `wp package install http://localhost:8080/remote-zip-test-command.zip`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/remote-zip-test-command
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/remote-zip-test-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

  Scenario: Install a package from a remote zip URL with files at archive root
    Given an empty directory
    And a composer-flat.json file:
      """
      {
        "name": "wp-cli-test/remote-zip-flat-command",
        "description": "Dummy flat-layout ZIP package for acceptance tests.",
        "type": "wp-cli-package"
      }
      """
    And a create-zip.php file:
      """
      <?php
      $zip = new ZipArchive();
      $zip->open( 'remote-zip-flat-command.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE );
      $zip->addFromString( 'composer.json', file_get_contents( 'composer-flat.json' ) );
      $zip->close();
      """
    And I run `php create-zip.php`
    And a PHP built-in web server

    When I run `wp package install http://localhost:8080/remote-zip-flat-command.zip`
    Then STDOUT should contain:
      """
      Installing package wp-cli-test/remote-zip-flat-command
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli-test/remote-zip-flat-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

  Scenario: Install from a remote zip URL with invalid zip contents
    Given an empty directory
    And an invalid.zip file:
      """
      this is not a zip archive
      """
    And a PHP built-in web server

    When I try `wp package install http://localhost:8080/invalid.zip`
    Then the return code should be 1
    And STDERR should contain:
      """
      ZipArchive failed to unzip
      """

  Scenario: Install from a remote zip URL that returns 404
    Given an empty directory
    And a PHP built-in web server

    When I try `wp package install http://localhost:8080/missing.zip`
    Then the return code should be 1
    And STDERR should contain:
      """
      Couldn't download package from 'http://localhost:8080/missing.zip' (HTTP code 404).
      """

  Scenario: Install from a remote zip URL that cannot be reached
    Given an empty directory

    When I try `wp package install http://localhost:1/unreachable.zip`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Failed to get url 'http://localhost:1/unreachable.zip'
      """

  @github-api
  Scenario: Install a package from Git using a shortened mixed-case package identifier but lowercase composer.json name
    Given an empty directory

    When I try `wp package install CapitalWPCLI/examplecommand`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: Package name mismatch...Updating from git name 'CapitalWPCLI/examplecommand' to composer.json name 'capitalwpcli/examplecommand'.
      """
    And STDOUT should contain:
      """
      Installing package capitalwpcli/examplecommand (dev-master)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering https://github.com/CapitalWPCLI/examplecommand.git as a VCS repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """
    And the {PACKAGE_PATH}composer.json file should contain:
      """
      "capitalwpcli/examplecommand"
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      "CapitalWPCLI/examplecommand"
      """

    When I run `wp package is-installed capitalwpcli/examplecommand`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                        |
      | capitalwpcli/examplecommand |

    When I run `wp hello-world`
    Then STDOUT should contain:
      """
      Success: Hello world.
      """

    When I run `wp package uninstall capitalwpcli/examplecommand`
    Then STDOUT should contain:
      """
      Removing require statement for package 'capitalwpcli/examplecommand' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """
    And the {PACKAGE_PATH}composer.json file should not contain:
      """
      capital
      """

  @github-api
  Scenario: Install a package from a remote ZIP
    Given an empty directory

    When I try `wp package install https://github.com/wp-cli/google-sitemap-generator.zip`
    Then STDERR should be:
      """
      Error: Couldn't download package from 'https://github.com/wp-cli/google-sitemap-generator.zip' (HTTP code 404).
      """

    When I run `wp package install https://github.com/wp-cli/google-sitemap-generator-cli/archive/main.zip`
    Then STDOUT should contain:
      """
      Installing package wp-cli/google-sitemap-generator-cli (dev-
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should contain:
      """
      Registering {PACKAGE_PATH}local/wp-cli-google-sitemap-generator-cli as a path repository...
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli/google-sitemap-generator-cli`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                                |
      | wp-cli/google-sitemap-generator-cli |

    When I run `wp google-sitemap`
    Then STDOUT should contain:
      """
      usage: wp google-sitemap rebuild
      """

    When I run `wp package uninstall wp-cli/google-sitemap-generator-cli`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli/google-sitemap-generator-cli' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """

    When I try `wp package is-installed wp-cli/google-sitemap-generator-cli`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli/google-sitemap-generator-cli
      """

  @gitlab-api
  Scenario: Install a package from a GitLab URL
    Given an empty directory

    When I try `wp package install https://gitlab.com/gitlab-examples/php.git`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/gitlab-examples/php/-/raw/master/composer.json'.
      """

  Scenario: Install a package at an existing path
    Given an empty directory
    And a path-command/command.php file:
      """
      <?php
      WP_CLI::add_command(
          'community-command',
          function () {
              WP_CLI::success( 'success!' );
          },
          array( 'when' => 'before_wp_load' )
      );
      """
    And a path-command/composer.json file:
      """
      {
        "name": "wp-cli/community-command",
        "description": "A demo community command.",
        "license": "MIT",
        "minimum-stability": "dev",
        "require": {
        },
        "autoload": {
          "files": [ "command.php" ]
        },
        "require-dev": {
          "behat/behat": "~2.5"
        }
      }
      """

    When I run `pwd`
    Then save STDOUT as {CURRENT_PATH}

    When I run `wp package install path-command`
    Then STDOUT should contain:
      """
      Installing package wp-cli/community-command
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should match /Registering .*?path-command as a path repository\.\.\./
    And STDOUT should contain:
      """
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli/community-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                            |
      | wp-cli/community-command        |

    When I run `wp community-command`
    Then STDOUT should be:
      """
      Success: success!
      """

    When I run `wp package uninstall wp-cli/community-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli/community-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """
    And the path-command directory should exist

    When I try `wp package is-installed wp-cli/community-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli/community-command
      """

  Scenario: Install a package at an existing path with a version constraint
    Given an empty directory
    And a path-command/command.php file:
      """
      <?php
      WP_CLI::add_command(
          'community-command',
          function () {
              WP_CLI::success( 'success!' );
          },
          array( 'when' => 'before_wp_load' )
      );
      """
    And a path-command/composer.json file:
      """
      {
        "name": "wp-cli/community-command",
        "description": "A demo community command.",
        "license": "MIT",
        "minimum-stability": "dev",
        "version": "0.2.0-beta",
        "require": {
        },
        "autoload": {
          "files": [ "command.php" ]
        },
        "require-dev": {
          "behat/behat": "~2.5"
        }
      }
      """

    When I run `pwd`
    Then save STDOUT as {CURRENT_PATH}

    When I run `wp package install path-command`
    Then STDOUT should contain:
      """
      Installing package wp-cli/community-command (0.2.0-beta)
      """
    # This path is sometimes changed on Macs to prefix with /private
    And STDOUT should contain:
      """
      {PACKAGE_PATH}composer.json to require the package...
      """
    And STDOUT should match /Registering .*?path-command as a path repository\.\.\./
    And STDOUT should contain:
      """
      Using Composer to install the package...
      """
    And STDOUT should contain:
      """
      Success: Package installed.
      """

    When I run `wp package is-installed wp-cli/community-command`
    Then the return code should be 0
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should be a table containing rows:
      | name                            |
      | wp-cli/community-command        |

    When I run `wp community-command`
    Then STDOUT should be:
      """
      Success: success!
      """

    When I run `wp package uninstall wp-cli/community-command`
    Then STDOUT should contain:
      """
      Removing require statement for package 'wp-cli/community-command' from
      """
    And STDOUT should contain:
      """
      Success: Uninstalled package.
      """
    And the path-command directory should exist

    When I try `wp package is-installed wp-cli/community-command`
    Then the return code should be 1
    And STDERR should be empty
    And STDOUT should be empty

    When I run `wp package list --fields=name`
    Then STDOUT should not contain:
      """
      wp-cli/community-command
      """

  Scenario: Warn with the package name when the GitHub API response cannot be decoded
    Given an empty directory
    And a mock-github-api.php file:
      """
      <?php
      // Answer GitHub API requests with a non-JSON body (as a proxy or captive portal page would).
      WP_CLI::add_hook(
          'http_request_options',
          static function ( $options, $method, $url ) {
              if ( 0 === strpos( $url, 'https://api.github.com/repos/' ) ) {
                  $options['transport'] = new class() implements \WpOrg\Requests\Transport {
                      public function request( $url, $headers = [], $data = [], $options = [] ) {
                          return "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\n\r\nnot json";
                      }
                      public function request_multiple( $requests, $options ) {
                          return [];
                      }
                      public static function test( $capabilities = [] ) {
                          return true;
                      }
                  };
              }
              return $options;
          }
      );
      """

    When I try `WP_CLI_REQUIRE=mock-github-api.php wp package install https://github.com/non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf.git`
    Then STDERR should contain:
      """
      Warning: Couldn't fetch default branch for package 'non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf' (failed to decode JSON response). Presuming default branch is 'master'.
      """
    And STDERR should not contain:
      """
      package '%s'
      """

  Scenario: Try to install bad packages
    Given an empty directory
    And a package-dir/composer.json file:
      """
      {
      }
      """
    And a package-dir-bad-composer/composer.json file:
      """
      {
      """
    And a package-dir/zero.zip file:
      """
      """

    When I try `wp package install https://github.com/non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf.git`
    Then the return code should be 1
    And STDERR should contain:
      """
      Warning: Couldn't download composer.json file from 'https://raw.githubusercontent.com/non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf/master/composer.json' (HTTP code 404). Presuming package name is 'non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf'.
      """

    When I try `wp package install https://github.com/wp-cli-test/private-repository.git`
    Then STDERR should contain:
      """
      Warning: Couldn't download composer.json file from 'https://raw.githubusercontent.com/wp-cli-test/private-repository/master/composer.json' (HTTP code 404). Presuming package name is 'wp-cli-test/private-repository'.
      """

    When I try `wp package install non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: shortened identifier 'non-existent-git-user-asdfasdf/non-existent-git-repo-asdfasdf' not found.
      """
    And STDOUT should be empty

    When I try `wp package install http://example.com/non-existent-zip-asdfasdf.zip`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Couldn't download package from 'http://example.com/non-existent-zip-asdfasdf.zip'
      """
    And STDOUT should be empty

    When I try `wp package install package-dir-bad-composer`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Invalid package: failed to parse composer.json file
      """
    # Split string up to get around Mac OS X inconsistencies with RUN_DIR
    And STDERR should contain:
      """
      /package-dir-bad-composer/composer.json' as json.
      """
    And STDOUT should be empty

    When I try `wp package install package-dir`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Invalid package: no name in composer.json file
      """
    # Split string up to get around Mac OS X inconsistencies with RUN_DIR
    And STDERR should contain:
      """
      /package-dir/composer.json'.
      """
    And STDOUT should be empty

    When I try `wp package install package-dir/zero.zip`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: ZipArchive failed to unzip 'package-dir/zero.zip': Not a zip archive (19).
      """
    And STDOUT should be empty

  Scenario: Reject a ZIP package whose composer.json name contains path-traversal components
    Given an empty directory
    And a create-malicious-package-zip.php file:
      """
      <?php
      $zip = new ZipArchive();
      $zip->open( 'traversal.zip', ZipArchive::CREATE );
      $zip->addFromString( 'traversal/composer.json', '{"name":"..","description":"path traversal test","type":"wp-cli-package"}' );
      $zip->addFromString( 'traversal/vendor/autoload.php', '<?php /* COMPROMISED */ ?>' );
      $zip->close();
      """
    When I run `php create-malicious-package-zip.php`

    # Use a dedicated packages directory so packages installed by other scenarios don't interfere.
    And I try `WP_CLI_PACKAGES_DIR=packages wp package install traversal.zip`
    Then the return code should be 1
    And STDERR should contain:
      """
      Error: Invalid package name '..':
      """
    And STDOUT should be empty
    And the packages/vendor/autoload.php file should not exist
    And the packages/local directory should not exist

  @github-api
  Scenario: Install package with --no-interaction fails fast on Git authentication errors
    Given an empty directory

    # Try to install from a repository that requires authentication
    # With --no-interaction and GIT_TERMINAL_PROMPT=0, Git will fail immediately
    # instead of prompting for credentials
    When I try `wp package install git@github.com:wp-cli/wp-cli-private-test.git --no-interaction`
    Then the return code should be 1
    # The command should fail fast without hanging
    And STDERR should contain:
      """
      Package installation failed
      """
    # Git should report it couldn't authenticate, not prompt
    And STDOUT should match /fatal:|Could not read from remote repository|Repository not found/

  Scenario: Resolve composer.json from GitLab and GitHub URLs with mixed-case hosts and .git suffixes
    Given an empty directory
    And a mock-git-hosts.php file:
      """
      <?php
      // Answer expected GitLab and GitHub requests offline and fail on any unexpected URL.
      WP_CLI::add_hook(
          'http_request_options',
          static function ( $options ) {
              $options['transport'] = new class() implements \WpOrg\Requests\Transport {
                  public function request( $url, $headers = [], $data = [], $options = [] ) {
                      $responses = [
                          'https://gitlab.com/group/sub/MyRepo/-/raw/main/composer.json'            => '{}',
                          'https://gitlab.com/1234/MyRepo/-/raw/main/composer.json'                 => '{}',
                          'https://gitlab.com/group/my.git-repo/-/raw/main/composer.json'           => '{}',
                          'https://api.github.com/repos/vendor/MyRepo'                              => '{"default_branch":"main"}',
                          'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'      => '{}',
                          'https://raw.githubusercontent.com/vendor/MyRepo/v1.2.3/composer.json'    => '{}',
                          'https://raw.githubusercontent.com/vendor/my.git-repo/main/composer.json' => '{}',
                          'https://raw.githubusercontent.com/my.git-org/MyRepo/main/composer.json'  => '{}',
                      ];
                      if ( ! isset( $responses[ $url ] ) ) {
                          throw new RuntimeException( "Unexpected HTTP request: {$url}" );
                      }
                      return "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n" . $responses[ $url ];
                  }
                  public function request_multiple( $requests, $options ) {
                      return [];
                  }
                  public static function test( $capabilities = [] ) {
                      return true;
                  }
              };
              return $options;
          }
      );
      """

    # `wp package` is a protected command, so load the mock via WP_CLI_REQUIRE rather than wp-cli.yml.
    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://GitLab.com/group/sub/MyRepo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/group/sub/MyRepo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install git@GitLab.com:group/sub/MyRepo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/group/sub/MyRepo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install git@gitlab.com:1234/MyRepo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/1234/MyRepo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://GITLAB.COM:secret@GitLab.com:443/group/sub/MyRepo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/group/sub/MyRepo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://gitlab.com/group/my.git-repo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/group/my.git-repo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://user:secret@gitlab.com/repo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Couldn't parse package name from expected path '<name>/<package>'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://GitHub.com/vendor/MyRepo.git`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install git@GitHub.com:vendor/MyRepo.git`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://gitlab.com/group/sub/MyRepo.GIT:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/group/sub/MyRepo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://github.com/vendor/MyRepo.GIT`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://github.com/vendor/MyRepo.Git:v1.2.3`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/v1.2.3/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install git@github.com:vendor/my.git-repo.GIT:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/my.git-repo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://github.com/my.git-org/MyRepo.git:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/my.git-org/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    # A trailing slash is ignored.
    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://github.com/vendor/MyRepo/`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://github.com/vendor/MyRepo.git/`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://github.com/vendor/MyRepo/:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://raw.githubusercontent.com/vendor/MyRepo/main/composer.json'.
      """
    And STDOUT should be empty

    When I try `WP_CLI_REQUIRE=mock-git-hosts.php WP_CLI_PACKAGES_DIR=packages wp package install https://gitlab.com/group/sub/MyRepo/:dev-main`
    Then the return code should be 1
    And STDERR should be:
      """
      Error: Invalid package: no name in composer.json file 'https://gitlab.com/group/sub/MyRepo/-/raw/main/composer.json'.
      """
    And STDOUT should be empty
