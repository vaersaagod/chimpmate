<?php

/**
 * ChimpMate example config file
 *
 * Copy to your Craft project's config folder as `chimpmate.php`. Supports Craft's multi-environment config
 * format. The setting names are Mailchimp Subscribe's, so a project moving over can rename
 * `config/mailchimp-subscribe.php`.
 */

use craft\helpers\App;

return [

    /*
     * The Mailchimp API key, data center suffix included (`...-us17`).
     */
    'apiKey' => App::env('MAILCHIMP_API_KEY'),

    /*
     * The audience to use when none is given.
     */
    'audienceId' => App::env('MAILCHIMP_AUDIENCE_ID'),

    /*
     * Whether new subscribers have to confirm by email.
     */
    'doubleOptIn' => true,

];
