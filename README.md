# Omnisend Core Plugin

[Omnisend](https://wordpress.org/plugins/omnisend/) is WordPress plugin that enables to use [Omnisend marketing automation tool](https://www.omnisend.com/) features
for WordPress website.

## Plugin features

-   Website connection to Omnisend [features](https://www.omnisend.com/features/))
-   Client to connect other plugins to Omnisend.

## Client

The plugin provides an SDK client to easily integrate with Omnisend API.

> [!IMPORTANT]  
> To use in your plugin you must check if wp-omnisend plugin is installed.
> Provided client will send data to Omnisend if it is connected.

You can find function references in the [client folder](https://github.com/omnisend/wp-omnisend/tree/main/omnisend/includes/SDK/V1).

### Examples

#### Ensuring that you can use Client

Before using Omnisend Client you need to ensure the following conditions:

-   Omnisend Plugin is installed `is_plugin_active( 'omnisend/class-omnisend-core-bootstrap.php' )`
-   Omnisend Plugin is up to date `class_exists( 'Omnisend\SDK\V1\Omnisend' )`
-   Omnisend is connected to account `Omnisend\SDK\V1\Omnisend::is_connected()`

If any of these conditions are false you should ask to resolve them.

#### Client Initialization

To send contact to the Omnisend you need to provide your integration name & version.

This is done by getting an actual client

` $client = \Omnisend\SDK\V1\Omnisend::get_client( 'integration name', 'integration version' );`

'integration name' - should be your integration name
'integration version' - should be your integration version


#### Save and update Contact

Here is how you can create new or update existing contact.

```php
$contact  = new Contact();

$contact->set_email( $email );
if ( $phone_number != '' ) {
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
} elseif ( $email_consent_unsubscribe ){
	$contact->set_email_unsubscriber();
}

if ( $phone_consent ) {
	$contact->set_phone_subscriber();
} elseif ( $phone_consent_unsubscribe ){
	$contact->set_phone_unsubscriber();
}

$client = \Omnisend\SDK\V1\Omnisend::get_client( 'integration name', 'integration version' );
	
$response = $client->save_contact( $contact );
```

#### Get Contact by email

Here is how you can get Contact information.

```php
$client = \Omnisend\SDK\V1\Omnisend::get_client( 'integration name', 'integration version' );
$response = $client->get_contact_by_email( $user_email );
$email_consent_status = $response->get_contact()->get_email_status();
$phone_number = $response->get_contact()->get_phone();
```

#### Customer events

Here is how you can send customer events.

```php
$contact  = new Contact();
$contact->set_email( $email );

$event =  new Event();
$event->set_contact( $contact );
$event->set_origin( 'api' );
$event->set_event_name( 'something hapened' );
$event->add_properties( 'pageUrl', $pageUrl );
$event->add_properties( 'pageTitle', $pageTitle );

$client = \Omnisend\SDK\V1\Omnisend::get_client( 'integration name', 'integration version' );

$response = $client->send_customer_event($event);
```

You can send contact identifiers and if contact exists, then event will be attributed for this contact, if not - new contact will be created and event will be attributed to this new contact

#### Error handling

If data provided is invalid or contact creation fails, then

```php
$response = $client->create_contact( $contact )
```

Will return `CreateContactResponse`. Depending on your integration logic you should handle the error i.e

```php
    if ( $response->get_wp_error()->has_errors() ) {
        error_log( 'Error in after_submission: ' . $response->get_wp_error()->get_error_message());
        return;
    }
```

If data provided is invalid or sending customer event fails, then

```php
$response = $client->send_customer_event( $event );
```

Will return `SendCustomerEventResponse`. Depending on your integration logic you should handle the error i.e

```php
    if ( $response->get_wp_error()->has_errors() ) {
        error_log( 'Error in after_submission: ' . $response->get_wp_error()->get_error_message() );
        return;
    }
```

## PHP Linting

WordPress.org team mandates our plugin to be linted
against [WordPress coding standards](https://github.com/WordPress/WordPress-Coding-Standards).

After each push to any branch `PHP Standards` action will run and all the PHP code will be linted. See action output for results.

### Linting locally

Tools needed:

-   php (7.4 version is recommended because at the time of writing WordPress coding standards support only up to 7.4 version);
-   composer (can be installed as described in https://getcomposer.org/doc/00-intro.md#installation-linux-unix-macos);

After installing those tools one can run in local plugin dir (plugin_woocommerce_api) helper script:

```shell
./lint.sh check
./lint.sh fix
```

or all commands manually. Following commands

```shell
composer update
composer install
```

install linting tool and standards. Then actual linting `phpcs` script can be initiated with

```shell
./vendor/squizlabs/php_codesniffer/bin/phpcs --ignore=.js --standard=WordPress omnisend-connect
```

A second `phpcbf` script can be run to automatically correct coding standard violations:

```shell
./vendor/squizlabs/php_codesniffer/bin/phpcbf --ignore=.js --standard=WordPress omnisend-connect
```

## Testing

Tools needed:

-   php (7.4 or greater);
-   composer (can be installed as described in https://getcomposer.org/doc/00-intro.md#installation-linux-unix-macos);

Run test locally:

```shell
./vendor/bin/phpunit tests/Omnisend/
```

Storefront JS tests (Node 18 or greater, no packages needed):

```shell
node --test "tests/js/*.test.js"
```

### Integration tests

`tests/Integration` runs the plugin inside a real WordPress (the readme's `Tested up to` version) with MySQL. Omnisend API calls are answered by `HttpStub`; any request without a queued response fails the test.

Tools needed: php with `mysqli`, composer, git, docker.

```shell
composer test:integration
```

This starts a `mysql:8.0` container on port 33306 (`DB_IMAGE`, `DB_PORT` override), installs WordPress into `.wordpress-develop/` (`WP_VERSION` overrides the version) and runs PHPUnit; extra arguments go to PHPUnit, e.g. `composer test:integration -- --filter PluginLoadTest`.

In CI the tests run only manually: Actions → Integration Tests → Run workflow on the branch, or `gh workflow run integration.yml --ref <branch>`.

## Plugin release

To release a new version of the plugin, you need to:

1. Run action `Update Plugin Version` - this will create PR with version upgrade in all necessary places.
2. Get PR approved and merge it. Action `Create GH Release` will create the tag and GitHub release automatically on merge.
3. Run action `Release plugin` from the new tag (select it in "Use workflow from") to publish to WordPress.org.

**WordPress.org asset size limits:** assets in `.wordpress-org/` are silently ignored by WordPress.org if oversized — icons (`icon-256x256.*`, `icon-128x128.*`, `icon.svg`) must be **under 1 MB**, banners under 4 MB, screenshots under 10 MB. An oversized icon results in the auto-generated "geopattern" placeholder being shown instead. Accepted icon formats: png, jpg, gif or svg.

## Creating a plugin zip per environment

Use `zip_plugin.sh` to build an installable zip for a specific environment. From the repo root:

```shell
./zip_plugin.sh <env>
```

Where `<env>` is one of:

| Environment | API domain         | Snippet domain      | Output zip         |
|-------------|--------------------|---------------------|--------------------|
| `dev`       | `omnisend-dev.work`| `omnisrc-dev.work`  | `omnisend-dev.zip` |
| `test`      | `omnisend.work`    | `omnisrc.work`      | `omnisend-test.zip`|
| `prod`      | `omnisend.com`     | `omnisnippet1.com`  | `omnisend-prod.zip`|

The script copies the `omnisend` plugin directory (excluding `node_modules`), rewrites production domains to the selected environment, and packages the result. For `dev` and `test`, asset versions in `build/*.asset.php` are also suffixed with `-<env>` so browsers pick up the rewritten bundles.

Build frontend assets first when needed (`npm run build` in the `omnisend` directory) before creating the zip.

### Test zip in Google Cloud Storage

The `Upload plugin to GCS` action builds `omnisend-test.zip` and uploads it to `gs://omnisend_testing_woocommerce/omnisend-test.zip`, where the polar-bear E2E tests install it from. It runs automatically on every push to `main`; to test a branch build instead, run the action manually on that branch (Actions → Upload plugin to GCS → Run workflow). The bucket always holds the most recently uploaded build.

## UI Changes

Plugin uses React. If you want to make changes run following commands in "omnisend" directory:

1. Install dependency `npm install`
2. For local development `npm start`
3. To release changes you need to build `npm run build`