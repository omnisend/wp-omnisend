# Omnisend Core Plugin

[Omnisend](https://wordpress.org/plugins/omnisend/) is a WordPress plugin that connects a WordPress website to [Omnisend](https://www.omnisend.com/) for email marketing, SMS, forms, and marketing automation.

## Requirements

- WordPress 4.7 or later
- PHP 7.4 or later

## Plugin Features

- Connects a WordPress site to an Omnisend account
- Provides a PHP SDK client (`Omnisend\SDK\V1`) so other WordPress plugins can send contacts and customer events to Omnisend

## SDK Client

The plugin exposes an SDK client in `omnisend/includes/SDK/V1/` for integrating other plugins with the Omnisend API.

> [!IMPORTANT]
> Check that the Omnisend plugin is installed, active, and connected before calling the client.

### Checking Availability

Before using the client, verify that:

- The Omnisend plugin is active: `is_plugin_active( 'omnisend/class-omnisend-core-bootstrap.php' )`
- The SDK class is available: `class_exists( 'Omnisend\SDK\V1\Omnisend' )`
- The site is connected to an Omnisend account: `\Omnisend\SDK\V1\Omnisend::is_connected()`

### Initializing the Client

Provide your integration name and version when requesting a client instance:

```php
$client = \Omnisend\SDK\V1\Omnisend::get_client( 'integration-name', '1.0.0' );
```

### Saving and Updating a Contact

```php
use Omnisend\SDK\V1\Contact;
use Omnisend\SDK\V1\Omnisend;

$contact = new Contact();
$contact->set_email( $email );

if ( $phone_number !== '' ) {
	$contact->set_phone( $phone_number );
}

$contact->set_first_name( $first_name );
$contact->set_last_name( $last_name );
$contact->set_birthday( $birthday );
$contact->set_postal_code( $postal_code );
$contact->set_address( $address );
$contact->set_state( $state );
$contact->set_country( $country );
$contact->set_city( $city );

if ( $email_consent ) {
	$contact->set_email_subscriber();
} elseif ( $email_consent_unsubscribe ) {
	$contact->set_email_unsubscriber();
}

if ( $phone_consent ) {
	$contact->set_phone_subscriber();
} elseif ( $phone_consent_unsubscribe ) {
	$contact->set_phone_unsubscriber();
}

$client   = Omnisend::get_client( 'integration-name', '1.0.0' );
$response = $client->save_contact( $contact );
```

### Getting a Contact by Email

```php
$client               = \Omnisend\SDK\V1\Omnisend::get_client( 'integration-name', '1.0.0' );
$response             = $client->get_contact_by_email( $user_email );
$email_consent_status = $response->get_contact()->get_email_status();
$phone_number         = $response->get_contact()->get_phone();
```

### Sending Customer Events

```php
use Omnisend\SDK\V1\Contact;
use Omnisend\SDK\V1\Event;
use Omnisend\SDK\V1\Omnisend;

$contact = new Contact();
$contact->set_email( $email );

$event = new Event();
$event->set_contact( $contact );
$event->set_origin( 'api' );
$event->set_event_name( 'custom_event_name' );
$event->add_properties( 'pageUrl', $page_url );
$event->add_properties( 'pageTitle', $page_title );

$client   = Omnisend::get_client( 'integration-name', '1.0.0' );
$response = $client->send_customer_event( $event );
```

If a contact with the given identifier already exists, the event is attributed to that contact; otherwise a new contact is created.

### Error Handling

Check the returned response for `WP_Error` instances:

```php
if ( $response->get_wp_error()->has_errors() ) {
	error_log( 'Omnisend error: ' . $response->get_wp_error()->get_error_message() );
	return;
}
```

## Development

### Frontend Assets

The admin UI uses React and `@wordpress/scripts` inside the `omnisend/` directory:

```shell
cd omnisend
npm install
npm start       # local development watcher
npm run build   # production build
npm run lint:js # JavaScript linting
```

### PHP Linting

PHP code follows [WordPress Coding Standards](https://github.com/WordPress/WordPress-Coding-Standards) configured in `.phpcs.xml`.

```shell
composer install
./vendor/bin/phpcs -s --ignore=node_modules,build/\* omnisend
```

To auto-fix coding standard issues:

```shell
./vendor/bin/phpcbf --ignore=node_modules,build/\* omnisend
```

You can also run `./lint.sh check` or `./lint.sh fix`.

### Testing

Unit tests (PHP 7.4+ and Composer):

```shell
./vendor/bin/phpunit tests/Omnisend/
```

Storefront JavaScript tests (Node 18+):

```shell
node --test "tests/js/*.test.js"
```

Integration tests run the plugin inside WordPress with MySQL (requires PHP with `mysqli`, Composer, Git, and Docker):

```shell
composer test:integration
```

This starts a `mysql:8.0` container on port `33306` (override with `DB_IMAGE` and `DB_PORT`), installs WordPress into `.wordpress-develop/` (override with `WP_VERSION`), and runs PHPUnit. Pass extra PHPUnit flags after `--`, for example:

```shell
composer test:integration -- --filter PluginLoadTest
```

## WordPress.org Assets

Assets in `.wordpress-org/` must stay within WordPress.org size limits: icons under 1 MB (`png`, `jpg`, `gif`, or `svg`), banners under 4 MB, and screenshots under 10 MB.

## License

GPLv3 or later. See `omnisend/readme.txt` for details.
