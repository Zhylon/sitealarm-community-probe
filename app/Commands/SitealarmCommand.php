<?php

namespace App\Commands;

use Throwable;
use App\Exceptions\ConfigException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\PendingRequest;
use LaravelZero\Framework\Commands\Command;
use Illuminate\Http\Client\ConnectionException;

/**
 * Base class for every probe CLI command.
 *
 * Handles the boilerplate shared by all probe commands: reading the
 * PROBE_* credentials from config, verifying them against the main
 * Sitealarm API, and exposing a pre-authenticated HTTP client to the
 * concrete command via start(). Subclasses only implement start() and
 * never talk to Http::/Cache:: directly for the initial handshake.
 */
abstract class SitealarmCommand extends Command
{
    /**
     * The probe's own attributes as returned by the main API on
     * verification (e.g. id, slug, name). Populated by checkSettings()
     * before start() runs; see verify().
     */
    private array $probe;

    /**
     * Pre-authenticated HTTP client (base URL + bearer token already set)
     * for talking to the main Sitealarm API. Populated by checkSettings()
     * before start() runs.
     */
    private PendingRequest $client;

    /**
     * Entry point invoked by the console kernel. Verifies the probe's
     * configuration/credentials first, then delegates the actual work to
     * the concrete command's start().
     *
     * @throws Throwable when the probe is misconfigured or cannot be
     *                   verified against the main API; see checkSettings().
     */
    public function handle(): int
    {
        $this->checkSettings();

        return $this->start();
    }

    /**
     * The verified probe's attributes (id, slug, name, ...), as returned
     * by the main Sitealarm API. Only valid after checkSettings() has run,
     * i.e. from within start() onwards.
     */
    public function probe(): array
    {
        return $this->probe;
    }

    /**
     * The pre-authenticated HTTP client for the main Sitealarm API. Only
     * valid after checkSettings() has run, i.e. from within start()
     * onwards. Prefer clientGet()/clientPost() over calling this directly.
     */
    public function client(): PendingRequest
    {
        return $this->client;
    }

    /**
     * Performs a GET request against the main Sitealarm API using the
     * pre-authenticated client.
     *
     * @param  string  $path  Path relative to the configured probe main URL.
     * @param  array  $data  Query parameters.
     *
     * @throws ConnectionException on network/DNS failures.
     */
    public function clientGet(
        string $path,
        array $data = [],
    ): Response {
        return $this->client()->get($path, $data);
    }

    /**
     * Performs a POST request against the main Sitealarm API using the
     * pre-authenticated client.
     *
     * @param  string  $path  Path relative to the configured probe main URL.
     * @param  array  $data  Request body, sent as JSON.
     *
     * @throws ConnectionException on network/DNS failures.
     */
    public function clientPost(
        string $path,
        array $data = [],
    ): Response {
        return $this->client()->post($path, $data);
    }

    /**
     * User agent string sent with every outbound monitoring check this
     * probe performs against third-party sites (see config/sitealarm.php).
     * Not used for calls to the main Sitealarm API.
     */
    protected function userAgent(): string
    {
        return config('sitealarm.user_agent');
    }

    /**
     * Validates the probe's configuration and, if it all looks sound,
     * verifies the probe against the main Sitealarm API and populates
     * probe() and client() for the concrete command to use.
     *
     * Runs on every single command invocation (there is no "setup once"
     * step) so it fails fast and loud rather than letting a command run
     * with a half-configured or unauthenticated client.
     *
     * @throws Throwable a ConfigException describing exactly which
     *                   setting is missing/invalid, or why verification
     *                   against the main API failed.
     */
    protected function checkSettings(): void
    {
        throw_if(empty($url = config('sitealarm.probe.main_url')), ConfigException::make('No main URL defined for this probe!'));
        throw_if(empty($probe = config('sitealarm.probe.location_slug')), ConfigException::make('No Slug configured in this probe!'));
        throw_if(empty($token = config('sitealarm.probe.location_token')), ConfigException::make('No Token configured in this probe!'));

        throw_unless($this->isActiveUrl($url), ConfigException::make('An invalid URL was provided for this probe!'));

        throw_if(empty($probeVerify = $this->verify($token, $url, $probe)), ConfigException::make('Could not verify probe!'));

        $this->probe = $probeVerify;
        $this->client = Http::withoutVerifying()->withToken($token)->baseUrl($url);
    }

    /**
     * Verifies this probe's credentials against the main Sitealarm API's
     * `/verify` endpoint and returns the probe's attributes on success.
     *
     * The result is cached per probe slug for `sitealarm.verify_ttl`
     * seconds (default 1 hour) to avoid hammering the main API on every
     * scheduled run - see the caveat about CACHE_STORE in
     * config/sitealarm.php.
     *
     * @param  string  $token  Bearer token identifying/authenticating this probe.
     * @param  string  $url  Base URL of the main Sitealarm API.
     * @param  string  $probe  This probe's location slug.
     *
     * @throws ConfigException if the request fails, or the API rejects
     *                         the credentials / returns an unexpected
     *                         response shape.
     *
     * @return array The verified probe's attributes (id, slug, name, ...).
     */
    protected function verify(
        string $token,
        string $url,
        string $probe,
    ): array {
        return Cache::remember(
            'probe-'.$probe,
            config('sitealarm.verify_ttl'),
            function () use ($url, $token, $probe) {
                try {
                    $result = Http::withToken($token)
                        ->withoutVerifying()
                        ->get($url.'/verify', [
                            'probe' => $probe,
                        ]);
                } catch (Throwable) {
                    // Network/DNS failures etc. - wrap in a ConfigException so the
                    // caller only ever has to deal with one exception type here.
                    throw ConfigException::make('Unable to process URL: '.$url);
                }

                if (! $result->successful()
                    || ! $result->json('probe.id')
                    || ! is_array($result->json('probe.attributes'))) {
                    throw ConfigException::make($result->json('message') ?: 'Unable to authenticate to this probe!');
                }

                return $result->json('probe.attributes');
            });
    }

    /**
     * Whether the given URL's host currently resolves via DNS (A/AAAA).
     * Used as a cheap sanity check before attempting to verify against it,
     * so a typo'd or unreachable main_url fails with a clear config error
     * instead of an opaque connection exception.
     */
    protected function isActiveUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (null === $host || false === $host) {
            return false;
        }

        return checkdnsrr($host, 'A') || checkdnsrr($host, 'AAAA');
    }

    /**
     * Runs the command's actual work. Called by handle() only after
     * probe()/client() have been populated by checkSettings().
     *
     * @return int A Command::SUCCESS/FAILURE exit code.
     */
    abstract protected function start(): int;
}
