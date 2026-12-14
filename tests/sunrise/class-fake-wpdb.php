<?php
/**
 * Minimal stand-in for $wpdb, used by the sunrise.php tests.
 *
 * @package JazzSequence\Tests\Sunrise
 */

/**
 * Records queries and returns canned rows.
 */
class Fake_Wpdb {

	/**
	 * Name of the sites table.
	 *
	 * @var string
	 */
	public $blogs = 'wp_blogs';

	/**
	 * Name of the networks table.
	 *
	 * @var string
	 */
	public $site = 'wp_site';

	/**
	 * Canned rows keyed by table name.
	 *
	 * @var array<string,object|null>
	 */
	public $rows = [];

	/**
	 * Every query run, in order.
	 *
	 * @var string[]
	 */
	public $queries = [];

	/**
	 * Substitute placeholders the way $wpdb->prepare() would, close enough for assertions.
	 *
	 * @param string $query   Query with %d placeholders.
	 * @param mixed  ...$args Values.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		return vsprintf( str_replace( '%d', '%s', $query ), $args );
	}

	/**
	 * Return the canned row for whichever table the query names.
	 *
	 * @param string $query SQL.
	 * @return object|null
	 */
	public function get_row( $query ) {
		$this->queries[] = $query;
		foreach ( $this->rows as $table => $row ) {
			if ( false !== strpos( $query, $table ) ) {
				return $row;
			}
		}
		return null;
	}
}
