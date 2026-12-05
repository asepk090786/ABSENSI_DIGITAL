<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'collabora' => [
        'url' => env('COLLABORA_URL', 'https://collabora.sman1-pontang.sch.id'),
        'wopi_host' => env('COLLABORA_WOPI_HOST', env('APP_URL')),
    ],

    'erapor' => [
        'sso_url' => env('ERAPOR_SSO_URL'),
        'sso_secret' => env('SIMADIS_SSO_SECRET'),
    ],

    'cbt_sso' => [
        'start_url' => env('CBT_SSO_START_URL'),
        'callback_url' => env('CBT_SSO_CALLBACK_URL'),
    ],

    'cbt_assessment_feed' => [
        'url' => env('CBT_ASSESSMENT_FEED_URL'),
        'api_key' => env('CBT_ASSESSMENT_FEED_API_KEY'),
    ],

    'integrations' => [
        'jwt_secret' => env('JWT_SECRET'),
        'erapor_sso_url' => env('ERAPOR_SSO_URL'),
        'simadis_sso_secret' => env('SIMADIS_SSO_SECRET'),
        'cbt_sso_start_url' => env('CBT_SSO_START_URL'),
        'cbt_sso_callback_url' => env('CBT_SSO_CALLBACK_URL'),
        'cbt_assessment_feed_url' => env('CBT_ASSESSMENT_FEED_URL'),
        'cbt_assessment_feed_api_key' => env('CBT_ASSESSMENT_FEED_API_KEY'),
    ],

];
