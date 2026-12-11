<?php

namespace Omnisend\Tests\Integration;

use Omnisend\Internal\Options;
use Omnisend\Internal\Snippet;
use Omnisend\Internal\UserMetaData;

final class ContactCookieScriptTest extends IntegrationTestCase {

	public function set_up(): void {
		parent::set_up();

		Options::set_brand_id( 'brand-1' );
		wp_dequeue_script( 'omnisend-contact-cookie' );
		wp_deregister_script( 'omnisend-contact-cookie' );
	}

	public function test_expect_contact_id_on_page_for_logged_in_user_with_contact(): void {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, UserMetaData::CONTACT_ID, 'contact-1' );
		wp_set_current_user( $user_id );

		Snippet::enqueue_contact_script();

		$this->assertTrue( wp_script_is( 'omnisend-contact-cookie', 'enqueued' ) );
		$this->assertStringContainsString( '"contactID":"contact-1"', wp_scripts()->get_data( 'omnisend-contact-cookie', 'data' ) );
	}

	public function test_expect_no_script_for_guest(): void {
		wp_set_current_user( 0 );

		Snippet::enqueue_contact_script();

		$this->assertFalse( wp_script_is( 'omnisend-contact-cookie', 'enqueued' ) );
	}

	public function test_expect_no_script_for_user_without_contact(): void {
		wp_set_current_user( self::factory()->user->create() );

		Snippet::enqueue_contact_script();

		$this->assertFalse( wp_script_is( 'omnisend-contact-cookie', 'enqueued' ) );
	}
}
