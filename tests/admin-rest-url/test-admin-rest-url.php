<?php
/**
 * Tests for the admin REST URL mu-plugin.
 *
 * WordPress builds the REST root from `home`, not `siteurl`. Once the public host (`home`) is
 * served by the headless frontend and WordPress lives on another host (`siteurl`), the block
 * editor would call a REST root on the frontend. The plugin points the REST URL at `siteurl`
 * inside wp-admin only, and the safe default matters most: with home and siteurl equal it must
 * change nothing, so it can ship before siteurl is changed.
 *
 * @package JazzSequence\Tests\AdminRestUrl
 *
 * phpcs:disable Squiz.Commenting.FunctionComment.Missing
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests for jazzsequence_admin_rest_url() and the filter that calls it.
 */
class Test_Admin_Rest_Url extends TestCase {

	private const HOME = 'https://jazzsequence.com';
	private const SITE = 'https://app.jazzsequence.com';

	public function test_rest_url_on_home_moves_to_siteurl(): void {
		$this->assertSame(
			'https://app.jazzsequence.com/wp-json/',
			jazzsequence_admin_rest_url( 'https://jazzsequence.com/wp-json/', self::HOME, self::SITE )
		);
	}

	public function test_path_and_query_are_kept(): void {
		$this->assertSame(
			'https://app.jazzsequence.com/wp-json/wp/v2/posts?per_page=1&_locale=user',
			jazzsequence_admin_rest_url( 'https://jazzsequence.com/wp-json/wp/v2/posts?per_page=1&_locale=user', self::HOME, self::SITE )
		);
	}

	public function test_plain_permalink_form_is_handled(): void {
		$this->assertSame(
			'https://app.jazzsequence.com/index.php?rest_route=/',
			jazzsequence_admin_rest_url( 'https://jazzsequence.com/index.php?rest_route=/', self::HOME, self::SITE )
		);
	}

	public function test_nothing_changes_when_home_and_siteurl_are_the_same(): void {
		$url = 'https://jazzsequence.com/wp-json/';
		$this->assertSame( $url, jazzsequence_admin_rest_url( $url, self::HOME, self::HOME ) );
		$this->assertSame( $url, jazzsequence_admin_rest_url( $url, self::HOME, self::HOME . '/' ), 'a trailing slash is not a difference' );
	}

	public function test_urls_that_are_not_on_home_are_left_alone(): void {
		foreach (
			[
				'https://recipes.jazzsequence.com/wp-json/'  => 'another site in the network',
				'https://example.org/wp-json/'               => 'another host',
				'https://jazzsequence.com.evil.example/wp-json/' => 'a host that merely starts with home',
				'https://jazzsequence.community/wp-json/'    => 'a longer name sharing the prefix',
				'http://jazzsequence.com/wp-json/'           => 'a different scheme',
			] as $url => $why
		) {
			$this->assertSame( $url, jazzsequence_admin_rest_url( $url, self::HOME, self::SITE ), $why );
		}
	}

	public function test_a_url_that_is_exactly_home_is_left_alone(): void {
		$this->assertSame( self::HOME, jazzsequence_admin_rest_url( self::HOME, self::HOME, self::SITE ), 'only paths under home are REST URLs' );
	}

	public function test_trailing_slashes_on_home_and_siteurl_are_tolerated(): void {
		$this->assertSame(
			'https://app.jazzsequence.com/wp-json/',
			jazzsequence_admin_rest_url( 'https://jazzsequence.com/wp-json/', self::HOME . '/', self::SITE . '/' )
		);
	}

	public function test_a_subdirectory_install_is_handled(): void {
		$this->assertSame(
			'https://app.example.com/wp/wp-json/',
			jazzsequence_admin_rest_url( 'https://example.com/blog/wp-json/', 'https://example.com/blog', 'https://app.example.com/wp' )
		);
	}

	public function test_empty_home_or_siteurl_changes_nothing(): void {
		$url = 'https://jazzsequence.com/wp-json/';
		$this->assertSame( $url, jazzsequence_admin_rest_url( $url, '', self::SITE ) );
		$this->assertSame( $url, jazzsequence_admin_rest_url( $url, self::HOME, '' ) );
	}

	public function test_it_is_registered_on_the_rest_url_filter(): void {
		$this->assertArrayHasKey( 'rest_url', $GLOBALS['jazzsequence_test']['filters'] );
		$this->assertContains( 'jazzsequence_admin_rest_url_filter', $GLOBALS['jazzsequence_test']['filters']['rest_url'] );
	}

	public function test_the_filter_rewrites_inside_wp_admin(): void {
		$this->set_context( true );

		$this->assertSame( 'https://app.jazzsequence.com/wp-json/', jazzsequence_admin_rest_url_filter( 'https://jazzsequence.com/wp-json/' ) );
	}

	public function test_the_filter_leaves_everything_outside_wp_admin_alone(): void {
		$this->set_context( false );
		$url = 'https://jazzsequence.com/wp-json/';

		$this->assertSame( $url, jazzsequence_admin_rest_url_filter( $url ), 'REST responses, feeds and the public site keep the public host' );
	}

	public function test_the_filter_is_inert_before_siteurl_is_changed(): void {
		$this->set_context( true, self::HOME, self::HOME );
		$url = 'https://jazzsequence.com/wp-json/';

		$this->assertSame( $url, jazzsequence_admin_rest_url_filter( $url ) );
	}

	public function test_the_filter_does_not_break_when_given_a_non_string(): void {
		$this->set_context( true );

		$this->assertSame( '', jazzsequence_admin_rest_url_filter( '' ) );
	}

	private function set_context( bool $is_admin, string $home = self::HOME, string $site = self::SITE ): void {
		$GLOBALS['jazzsequence_test']['is_admin'] = $is_admin;
		$GLOBALS['jazzsequence_test']['home']     = $home;
		$GLOBALS['jazzsequence_test']['site']     = $site;
	}

	protected function tearDown(): void {
		$GLOBALS['jazzsequence_test']['is_admin'] = false;
		$GLOBALS['jazzsequence_test']['home']     = self::HOME;
		$GLOBALS['jazzsequence_test']['site']     = self::SITE;
	}
}
