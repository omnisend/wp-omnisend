<?php
namespace Omnisend\Internal;

use PHPUnit\Framework\TestCase;
use WP_Http_Test_Stub;
use WP_User;

require_once( __DIR__ . '/../../dependencies/dependencies.php' );

final class SyncTest extends TestCase
{
    private const USER_ID = 7;
    private const EMAIL = 'user@example.com';
    private const CONTACT_ID = 'contact-abc';

    protected function setUp(): void
    {
        WP_Http_Test_Stub::reset();
        wp_test_reset_options();

        Options::set_api_key('brandid-secret');
        wp_test_add_user(new WP_User(self::USER_ID, self::EMAIL));
        unset($_COOKIE['omnisendContactID']);
    }

    protected function tearDown(): void
    {
        unset($_COOKIE['omnisendContactID']);
    }

    private function queue_lookup_found(string $contact_id): void
    {
        WP_Http_Test_Stub::queue(
            WP_Http_Test_Stub::response(200, array('contacts' => array(array('id' => $contact_id))))
        );
    }

    private function queue_lookup_not_found(): void
    {
        WP_Http_Test_Stub::queue(WP_Http_Test_Stub::response(200, array('contacts' => array())));
    }

    private function queue_write(string $contact_id): void
    {
        WP_Http_Test_Stub::queue(WP_Http_Test_Stub::response(200, array('id' => $contact_id)));
        WP_Http_Test_Stub::queue(WP_Http_Test_Stub::response(202, ''));
    }

    private function request_count(string $method): int
    {
        return count(
            array_filter(
                WP_Http_Test_Stub::$requests,
                function ($request) use ($method) {
                    return $request['method'] === $method;
                }
            )
        );
    }

    public function test_first_sync_creates_contact_and_binds_its_id(): void
    {
        $this->queue_lookup_not_found();
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame(self::CONTACT_ID, UserMetaData::get_contact_id(self::USER_ID));
        $this->assertTrue(UserMetaData::has_synced(self::USER_ID));
        $this->assertSame(2, $this->request_count('POST'));
    }

    public function test_sync_writes_to_contact_bound_to_the_user(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::CONTACT_ID, self::CONTACT_ID);

        $this->queue_lookup_found(self::CONTACT_ID);
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertTrue(UserMetaData::has_synced(self::USER_ID));
        $this->assertSame(2, $this->request_count('POST'));
    }

    public function test_sync_refuses_to_write_a_contact_bound_to_someone_else(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::CONTACT_ID, self::CONTACT_ID);

        $this->queue_lookup_found('someone-elses-contact');

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame('ERROR', get_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, true));
        $this->assertSame(0, $this->request_count('POST'));
    }

    public function test_never_synced_user_cannot_take_over_an_existing_contact(): void
    {
        $this->queue_lookup_found('preexisting-contact');

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame('ERROR', get_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, true));
        $this->assertSame('', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(0, $this->request_count('POST'));
    }

    public function test_previously_synced_user_adopts_the_contact_under_their_email(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, gmdate(DATE_ATOM));

        $this->queue_lookup_found('legacy-contact');
        $this->queue_write('legacy-contact');

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame('legacy-contact', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(2, $this->request_count('POST'));
    }

    public function test_email_change_to_an_address_without_a_contact_rebinds(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::CONTACT_ID, 'old-contact');

        $this->queue_lookup_not_found();
        $this->queue_write('new-contact');

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame('new-contact', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(2, $this->request_count('POST'));
    }

    public function test_lookup_failure_does_not_write(): void
    {
        WP_Http_Test_Stub::queue(WP_Http_Test_Stub::response(500, 'server error'));

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame('ERROR', get_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, true));
        $this->assertSame(0, $this->request_count('POST'));
    }

    public function test_previously_synced_user_cannot_adopt_existing_contact_after_email_change(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, gmdate(DATE_ATOM));

        $this->queue_lookup_found('victim-contact');

        Sync::identify_user_on_profile_update(self::USER_ID, new WP_User(self::USER_ID, 'old@example.com'));

        $this->assertSame('ERROR', get_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, true));
        $this->assertSame('', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(0, $this->request_count('POST'));

        $this->queue_lookup_found('victim-contact');

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame('', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(0, $this->request_count('POST'));
    }

    public function test_previously_synced_user_email_change_to_new_address_binds_new_contact(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, gmdate(DATE_ATOM));

        $this->queue_lookup_not_found();
        $this->queue_write('new-contact');

        Sync::identify_user_on_profile_update(self::USER_ID, new WP_User(self::USER_ID, 'old@example.com'));

        $this->assertSame('new-contact', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(2, $this->request_count('POST'));
    }

    public function test_previously_synced_user_profile_update_without_email_change_adopts_contact(): void
    {
        update_user_meta(self::USER_ID, UserMetaData::LAST_SYNC, gmdate(DATE_ATOM));

        $this->queue_lookup_found('legacy-contact');
        $this->queue_write('legacy-contact');

        Sync::identify_user_on_profile_update(self::USER_ID, new WP_User(self::USER_ID, self::EMAIL));

        $this->assertSame('legacy-contact', UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame(2, $this->request_count('POST'));
    }

    public function test_sync_does_not_set_contact_cookie(): void
    {
        $this->queue_lookup_not_found();
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame(self::CONTACT_ID, UserMetaData::get_contact_id(self::USER_ID));
        $this->assertArrayNotHasKey('omnisendContactID', $_COOKIE);
    }

    public function test_sync_removes_contact_cookie_of_another_contact(): void
    {
        $_COOKIE['omnisendContactID'] = 'other-contact';
        $this->queue_lookup_not_found();
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertArrayNotHasKey('omnisendContactID', $_COOKIE);
    }

    public function test_sync_keeps_contact_cookie_of_the_same_contact(): void
    {
        $_COOKIE['omnisendContactID'] = self::CONTACT_ID;
        $this->queue_lookup_not_found();
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame(self::CONTACT_ID, $_COOKIE['omnisendContactID']);
    }

    public function test_sync_removes_contact_cookie_of_another_contact_when_user_is_current(): void
    {
        $GLOBALS['wp_test_current_user_id'] = self::USER_ID;
        $_COOKIE['omnisendContactID'] = 'other-contact';
        $this->queue_lookup_not_found();
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertArrayNotHasKey('omnisendContactID', $_COOKIE);
    }

    public function test_sync_keeps_admin_contact_cookie_when_admin_saves_another_user(): void
    {
        $GLOBALS['wp_test_current_user_id'] = 1;
        $_COOKIE['omnisendContactID'] = 'admin-contact';
        $this->queue_lookup_not_found();
        $this->queue_write(self::CONTACT_ID);

        Sync::identify_user_by_id(self::USER_ID);

        $this->assertSame(self::CONTACT_ID, UserMetaData::get_contact_id(self::USER_ID));
        $this->assertSame('admin-contact', $_COOKIE['omnisendContactID']);
    }
}
