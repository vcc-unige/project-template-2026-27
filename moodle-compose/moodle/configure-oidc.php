<?php

define('CLI_SCRIPT', true);
require('/var/www/moodle/config.php');
require_once($CFG->libdir . '/filelib.php');

use core\oauth2\issuer;
use core\oauth2\endpoint;
use core\oauth2\service\custom;
use core\oauth2\user_field_mapping;

function required_env(string $name): string {
    $value = getenv($name);

    if ($value === false || $value === '') {
        throw new RuntimeException(
            "Missing environment variable: $name"
        );
    }

    return $value;
}

function read_secret(string $name): string {
    // Prefer a secret file; accept an environment value for local testing.
    $path = getenv($name . '_FILE');

    if ($path !== false && $path !== '') {
        $value = @file_get_contents($path);

        if ($value === false) {
            throw new RuntimeException(
                "Cannot read secret file: $path"
            );
        }

        $value = rtrim($value, "\r\n");

        if ($value === '') {
            throw new RuntimeException(
                "Empty secret file: $path"
            );
        }

        return $value;
    }

    return required_env($name);
}

$step = 'initialization';
$clientsecret = '';

try {
    $baseurl = rtrim(required_env('OIDC_ISSUER'), '/');
    $clientid = required_env('OIDC_CLIENT_ID');
    $clientsecret = read_secret('OIDC_CLIENT_SECRET');

    // Run configuration APIs as a Moodle administrator.
    $admin = get_admin();

    if (!$admin) {
        throw new RuntimeException(
            'No administrator found. Install Moodle first.'
        );
    }

    \core\session\manager::set_user($admin);

    // Allow the Docker address range for this lab.
    // Preserve all other blocklist entries.
    $step = 'updating the cURL blocklist';
    echo "Updating cURL blocklist...\n";

    $blocked = preg_split(
        '/\R/',
        $CFG->curlsecurityblockedhosts ?? ''
    );

    $blocked = array_filter(
        array_map('trim', $blocked),
        fn(string $entry) =>
            $entry !== '' && $entry !== '172.16.0.0/12'
    );

    $CFG->curlsecurityblockedhosts = implode("\n", $blocked);
    set_config(
        'curlsecurityblockedhosts',
        $CFG->curlsecurityblockedhosts
    );

    // Enable OAuth2 without disabling other authentication methods.
    $step = 'enabling OAuth2';
    echo "Enabling OAuth2...\n";

    $methods = array_filter(
        array_map('trim', explode(',', $CFG->auth ?? ''))
    );

    $methods[] = 'oauth2';
    $CFG->auth = implode(',', array_unique($methods));
    set_config('auth', $CFG->auth);

    // Find the provider by its base URL.
    $step = 'saving the provider';
    echo "Saving provider...\n";

    $provider = issuer::get_record([
        'baseurl' => $baseurl,
    ]);

    if (!$provider) {
        $provider = new issuer();
        $provider->set('name', 'authelia');
    }

    $provider->set('baseurl', $baseurl);
    $provider->set('clientid', $clientid);
    $provider->set('clientsecret', $clientsecret);
    $provider->set('basicauth', 1);
    $provider->set('scopessupported', 'openid profile email');
    $provider->set('showonloginpage', issuer::LOGINONLY);
    $provider->set('loginpagename', 'Authelia');
    $provider->set('enabled', 1);
    $provider->set('requireconfirmation', 0);
    $provider->set('image', '');
    $provider->save();

    $issuerid = $provider->get('id');

    // Discover the provider endpoints.
    $step = 'discovering endpoints';
    echo "Discovering endpoints...\n";

    custom::discover_endpoints($provider);

    // Configure the user field mappings managed by this script.
    foreach ([
        'username' => 'sub',
        'email' => 'email',
        'firstname' => 'given_name',
        'lastname' => 'family_name',
    ] as $internal => $external) {
        $step = "mapping $external to $internal";
        echo "Mapping $external to $internal...\n";

        // Replace previous mappings for this internal field.
        // Roll back this replacement if creation fails.
        $transaction = $DB->start_delegated_transaction();

        try {
            foreach (user_field_mapping::get_records([
                'issuerid' => $issuerid,
                'internalfield' => $internal,
            ]) as $mapping) {
                $mapping->delete();
            }

            $mapping = new user_field_mapping();
            $mapping->set('issuerid', $issuerid);
            $mapping->set('externalfield', $external);
            $mapping->set('internalfield', $internal);
            $mapping->create();

            $transaction->allow_commit();
        } catch (\Throwable $error) {
            $transaction->rollback($error);
        }
    }

    $step = 'checking login availability';

    if (!$provider->is_available_for_login()) {
        throw new RuntimeException(
            'Provider saved but unavailable for login.'
        );
    }

    echo "Authelia configured successfully.\n";
    exit(0);

} catch (\Throwable $error) {
    $message = $error->getMessage();

    if ($clientsecret !== '') {
        $message = str_replace(
            $clientsecret,
            '[REDACTED]',
            $message
        );
    }

    fwrite(STDERR, "Failed while $step: $message\n");

    // Print only the first diagnostic line.
    // Avoid dumping SQL statements and secret parameters.
    if ($error instanceof \dml_exception && !empty($error->debuginfo)) {
        $detail = strtok($error->debuginfo, "\r\n");

        if ($clientsecret !== '') {
            $detail = str_replace(
                $clientsecret,
                '[REDACTED]',
                $detail
            );
        }

        fwrite(STDERR, "Database error: $detail\n");
    }

    exit(1);
}