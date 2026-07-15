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

abstract class SitealarmCommand extends Command
{
    private array $probe;

    private PendingRequest $client;

    /**
     * @throws Throwable
     */
    public function handle(): int
    {
        $this->checkSettings();

        return $this->start();
    }

    public function probe(): array
    {
        return $this->probe;
    }

    public function client(): PendingRequest
    {
        return $this->client;
    }

    /**
     * @throws ConnectionException
     */
    public function clientGet(
        string $path,
        array $data = [],
    ): Response {
        return $this->client()->get($path, $data);
    }

    public function clientPost(
        string $path,
        array $data = [],
    ): Response {
        return $this->client()->post($path, $data);
    }

    protected function userAgent(): string
    {
        return config('sitealarm.user_agent');
    }

    /**
     * @throws Throwable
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
     * @throws ConfigException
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

    protected function isActiveUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (null === $host || false === $host) {
            return false;
        }

        return checkdnsrr($host, 'A') || checkdnsrr($host, 'AAAA');
    }

    abstract protected function start(): int;
}
