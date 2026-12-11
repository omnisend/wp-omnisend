<?php
/**
 * Omnisend plugin
 *
 * @package OmnisendPlugin
 */

namespace Omnisend\Internal;

defined( 'ABSPATH' ) || die( 'no direct access' );

class Snippet {

	private const CONTACT_COOKIE = 'omnisendContactID';

	public static function add() {
		$brand_id = Options::get_brand_id();
		if ( $brand_id ) {
			require_once __DIR__ . '/../../view/snippet.html';
		}
	}

	/**
	 * The contact cookie is written in the browser after marketing consent, so a logged-in user gets
	 * their bound contact ID on the page and the script waits for the consent API before using it.
	 */
	public static function enqueue_contact_script() {
		if ( ! Options::get_brand_id() || ! is_user_logged_in() ) {
			return;
		}

		$contact_id = UserMetaData::get_contact_id( get_current_user_id() );
		if ( '' === $contact_id ) {
			return;
		}

		wp_enqueue_script(
			'omnisend-contact-cookie',
			plugins_url( 'assets/js/contact-cookie.js', dirname( __DIR__, 2 ) . '/class-omnisend-core-bootstrap.php' ),
			array(),
			OMNISEND_CORE_PLUGIN_VERSION,
			true
		);
		wp_localize_script( 'omnisend-contact-cookie', 'omnisendContact', array( 'contactID' => $contact_id ) );
	}

	/**
	 * Removes a contact cookie that belongs to another contact. It is removed on the site host and on the
	 * host without "www.", where the Omnisend snippet sets it.
	 *
	 * @param string $contact_id
	 */
	public static function remove_other_contact_cookie( string $contact_id ) {
		$current = isset( $_COOKIE[ self::CONTACT_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::CONTACT_COOKIE ] ) ) : '';
		if ( '' === $current || $current === $contact_id ) {
			return;
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( array_unique( array( $host, preg_replace( '/^www\./i', '', $host ) ) ) as $domain ) {
			setcookie( self::CONTACT_COOKIE, '', 1, '/', $domain );
		}
		unset( $_COOKIE[ self::CONTACT_COOKIE ] );
	}
}
