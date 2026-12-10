<?php
/**
 * Omnisend Contact Utils
 *
 * @package OmnisendClient
 */

namespace Omnisend\Internal;

use Omnisend\SDK\V1\Client;
use Omnisend\SDK\V1\Contact;
use Omnisend\SDK\V1\Omnisend;

! defined( 'ABSPATH' ) && die( 'no direct access' );

class Sync {

	/**
	 * Syncs the user to Omnisend and binds the contact ID. The contact cookie is set later in the browser,
	 * only after marketing consent (see Snippet::enqueue_contact_script).
	 *
	 * @param $user_id
	 * @return void
	 */
	public static function identify_user_by_id( $user_id ): void {
		$user = get_userdata( $user_id );
		if ( $user ) {
			$omnisend_contact_id = self::sync_contact( $user );
			if ( $omnisend_contact_id && self::is_own_request( (int) $user_id ) ) {
				Snippet::remove_other_contact_cookie( $omnisend_contact_id );
			}
		}
	}

	/**
	 * Hooks also fire when an admin adds or edits another user; the request's cookies then belong to the admin.
	 *
	 * @param int $user_id
	 * @return bool
	 */
	private static function is_own_request( int $user_id ): bool {
		$current_user_id = get_current_user_id();

		return 0 === $current_user_id || $current_user_id === $user_id;
	}

	/**
	 * A user synced before the contact binding existed may adopt the contact under their email only while
	 * that email stays the same, so an email change drops the legacy sync mark.
	 *
	 * @param int            $user_id
	 * @param \WP_User|mixed $old_user_data
	 * @return void
	 */
	public static function identify_user_on_profile_update( $user_id, $old_user_data = null ): void {
		$user = get_userdata( $user_id );
		if ( $user && $old_user_data instanceof \WP_User && strtolower( $old_user_data->user_email ) !== strtolower( $user->user_email ) && '' === UserMetaData::get_contact_id( $user_id ) ) {
			UserMetaData::clear_sync( $user_id );
		}

		self::identify_user_by_id( $user_id );
	}

	/**
	 * @param int $limit number of users to sync
	 */
	public static function sync_contacts( int $limit = 100 ): void {
		$wp_user_query = new \WP_User_Query(
			array(
				'number'     => $limit,
				// meta_query is required to work as sync information is stored in contact metadata.
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => UserMetaData::LAST_SYNC,
						'compare' => 'NOT EXISTS',
						'value'   => '',
					),
				),
			)
		);
		$users         = $wp_user_query->get_results();

		if ( empty( $users ) ) {
			wp_clear_scheduled_hook( OMNISEND_CORE_CRON_SYNC_CONTACT );
			return;
		}

		foreach ( $users as $user ) {
			self::sync_contact( $user );
		}
	}

	/**
	 * @param \WP_User $user
	 * @return string
	 */
	private static function sync_contact( $user ): string {
		$contact = new Contact();
		$contact->add_tag( 'WordPress' );

		if ( ! filter_var( $user->user_email, FILTER_VALIDATE_EMAIL ) ) {
			UserMetaData::mark_sync_skipped( $user->ID );
			return '';
		}

		$contact->set_email( $user->user_email );

		$first_name = get_user_meta( $user->ID, 'first_name', true );
		if ( $first_name ) {
			$contact->set_first_name( $first_name );
		}

		$last_name = get_user_meta( $user->ID, 'last_name', true );
		if ( $last_name ) {
			$contact->set_last_name( $last_name );
		}

		$roles        = get_user_meta( $user->ID, 'wp_capabilities', true );
		$parsed_roles = array();
		if ( is_array( $roles ) ) {
			foreach ( $roles as $role => $active ) {
				if ( $active ) {
					$parsed_roles[] = $role;
				}
			}

			if ( ! empty( $parsed_roles ) ) {
				$contact->add_custom_property( 'wordpress_roles', array_unique( $parsed_roles ) );
			}
		}

		$client = Omnisend::get_client( OMNISEND_CORE_PLUGIN_NAME, OMNISEND_CORE_PLUGIN_VERSION );
		if ( ! self::user_owns_contact_with_email( $client, $user ) ) {
			UserMetaData::mark_sync_error( $user->ID );
			return '';
		}

		$response = $client->create_contact( $contact );
		if ( $response->get_contact_id() ) {
			UserMetaData::mark_synced( $user->ID, $response->get_contact_id() );
		} else {
			UserMetaData::mark_sync_error( $user->ID );
		}

		return $response->get_contact_id();
	}

	/**
	 * Whether the user may write to the Omnisend contact registered under their email address.
	 *
	 * The write below upserts by email, so an address the user does not own would let them overwrite
	 * someone else's contact. The contact this plugin synced for the user is bound in user meta; users
	 * synced before the binding existed may adopt the contact found under their current email once,
	 * everyone else's write to an already existing contact is refused.
	 */
	private static function user_owns_contact_with_email( Client $client, \WP_User $user ): bool {
		$lookup       = $client->get_contact_by_email( $user->user_email );
		$lookup_error = $lookup->get_wp_error();

		if ( $lookup_error->has_errors() ) {
			return ApiResponse::ERROR_NOT_FOUND === $lookup_error->get_error_code();
		}

		$bound_contact_id = UserMetaData::get_contact_id( $user->ID );
		if ( '' !== $bound_contact_id ) {
			return $bound_contact_id === $lookup->get_contact()->get_id();
		}

		return UserMetaData::has_synced( $user->ID );
	}
}
