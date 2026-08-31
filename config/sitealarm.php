<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Documentation URL
    |--------------------------------------------------------------------------
    |
    | Shown to the user in error messages (see App\Exceptions\ConfigException)
    | so a misconfigured probe points people at setup help instead of a bare
    | stack trace.
    |
    */
    'docs_url' => 'https://docs.sitealarm.app',

    /*
    |--------------------------------------------------------------------------
    | Support Email
    |--------------------------------------------------------------------------
    |
    | Shown alongside the documentation URL in error messages as a fallback
    | contact for issues the docs don't cover.
    |
    */
    'hello_mail' => 'hello@sitealarm.app',

    /*
    |--------------------------------------------------------------------------
    | User Agent
    |--------------------------------------------------------------------------
    |
    | Sent with every outbound HTTP check performed by this probe (see
    | App\Commands\ProbeMonitorCommand::checkMonitor) so that monitored sites
    | can identify Sitealarm traffic in their own access logs.
    |
    */
    'user_agent' => 'Mozilla/5.0 (compatible; Sitealarm/4.4; +https://docs.sitealarm.app/)',

    /*
    |--------------------------------------------------------------------------
    | Probe Verification TTL
    |--------------------------------------------------------------------------
    |
    | Number of seconds the result of App\Commands\SitealarmCommand::verify()
    | is cached for, keyed per probe slug. Every command run re-verifies the
    | probe against the main Sitealarm API before doing any work; caching
    | that call avoids hitting the API on every single scheduled run (which,
    | with the default `everyMinute()` schedules, would otherwise be once a
    | minute).
    |
    | This only has an effect if CACHE_STORE is set to a driver that persists
    | between CLI processes (e.g. "file"). The default "array" driver lives
    | only in memory for the duration of a single command invocation, so the
    | cache is always empty on the next run and this TTL is effectively
    | ignored. See .env.example.
    |
    */
    'verify_ttl' => 60 * 60,

    /*
    |--------------------------------------------------------------------------
    | Probe Identity & Credentials
    |--------------------------------------------------------------------------
    |
    | Identifies this probe to the main Sitealarm API and authenticates its
    | requests. All three values are provided by Sitealarm when a new probe
    | location is created and must be set via the environment - see
    | .env.example for the corresponding PROBE_* variables.
    |
    | These are secrets: never commit real values for `location_token` here,
    | and never hardcode them anywhere other than a local, gitignored .env
    | file. This file only reads them via env(); the defaults below are
    | intentionally empty so a missing .env fails loudly (see
    | SitealarmCommand::checkSettings()) instead of silently probing with a
    | placeholder.
    |
    | - main_url:       Base URL of the Sitealarm API this probe reports to.
    | - location_token: Bearer token authenticating this probe's requests.
    | - location_slug:  Unique slug identifying this probe location.
    |
    */
    'probe' => [
        'main_url'       => env('PROBE_MAIN_URL', ''),
        'location_token' => env('PROBE_LOCATION_TOKEN', ''),
        'location_slug'  => env('PROBE_LOCATION_SLUG', ''),
    ],

];
