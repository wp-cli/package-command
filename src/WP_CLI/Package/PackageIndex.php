<?php

namespace WP_CLI\Package;

use RuntimeException;
use WP_CLI\Utils;

/**
 * Reads the legacy Composer repository without loading Composer.
 */
class PackageIndex {

	/**
	 * @var bool
	 */
	private $insecure;

	/**
	 * @param bool $insecure Whether to retry downloads without certificate validation.
	 */
	public function __construct( $insecure = false ) {
		$this->insecure = $insecure;
	}

	/**
	 * @return array<string, array{name: string, description: string, authors: string, versions: list<int|string>}> Packages keyed by their original names.
	 */
	public function packages() {
		$base     = 'https://wp-cli.org/package-index/';
		$index    = $this->fetch( $base . 'packages.json' );
		$packages = self::parse( $index['data'] );
		$includes = isset( $index['data']['includes'] ) && is_array( $index['data']['includes'] ) ? $index['data']['includes'] : [];
		foreach ( $includes as $file => $metadata ) {
			$include = $this->fetch( $base . $file );
			// The index names each include by its SHA-1, as Composer repositories do; a mismatch is a bad download.
			if ( is_array( $metadata ) && isset( $metadata['sha1'] ) && ( ! is_string( $metadata['sha1'] ) || ! hash_equals( strtolower( $metadata['sha1'] ), sha1( $include['body'] ) ) ) ) {
				throw new RuntimeException( "Package index include failed SHA-1 verification: {$file}" );
			}
			$packages = array_replace( $packages, self::parse( $include['data'] ) );
		}
		return $packages;
	}

	/**
	 * @param string $url URL to fetch.
	 * @return array{data: array<mixed>, body: string} Decoded JSON and the bytes it came from.
	 */
	private function fetch( $url ) {
		$response = Utils\http_request(
			'GET',
			$url,
			null,
			[],
			[
				'insecure'      => $this->insecure,
				'halt_on_error' => false,
			]
		);
		$data     = json_decode( $response->body, true );
		if ( 200 !== $response->status_code || ! is_array( $data ) ) {
			throw new RuntimeException( "Failed to read package index: {$url}" );
		}
		return [
			'data' => $data,
			'body' => (string) $response->body,
		];
	}

	/**
	 * @param array<mixed> $data Decoded package index JSON.
	 * @return array<string, array{name: string, description: string, authors: string, versions: list<int|string>}> Packages in index order, with versions in index order.
	 */
	public static function parse( array $data ) {
		$packages = [];
		$entries  = isset( $data['packages'] ) && is_array( $data['packages'] ) ? $data['packages'] : [];
		foreach ( $entries as $name => $versions ) {
			if ( ! is_string( $name ) || ! is_array( $versions ) ) {
				continue;
			}
			$first             = reset( $versions );
			$first             = is_array( $first ) ? $first : [];
			$authors           = isset( $first['authors'] ) && is_array( $first['authors'] ) ? $first['authors'] : [];
			$packages[ $name ] = [
				'name'        => isset( $first['name'] ) && is_string( $first['name'] ) ? $first['name'] : $name,
				'description' => isset( $first['description'] ) && is_string( $first['description'] ) ? $first['description'] : '',
				'authors'     => implode( ', ', array_column( $authors, 'name' ) ),
				'versions'    => array_keys( $versions ),
			];
		}
		return $packages;
	}
}
