# Sitealarm Community Probe

A lightweight CLI agent that runs uptime checks on behalf of [Sitealarm](https://sitealarm.app) from a
server of your own, and reports the results back to the main Sitealarm API.

Sitealarm monitors websites from its main location in Frankfurt, Germany. A **probe** (or "location")
is an additional server, run by the community, that checks the same monitors from a different vantage
point. A probe never decides on its own whether a site is down or triggers an alert — it only performs
checks and reports raw results back; all alerting decisions are made by the main Sitealarm server. This
means running a probe carries no responsibility for uptime decisions, just for keeping the process
running.

## Requirements

- PHP 8.2 or newer, with the `ext-json` extension (default on virtually every install)
- [Composer](https://getcomposer.org) — only if you run the probe from source (see below)
- A server with a public IP address and **outbound** HTTPS access to Sitealarm's API
- No inbound port needs to be open: the probe only ever pulls work from the main server, it never
  receives incoming connections

## Getting probe credentials

Before you can run a probe, Sitealarm needs to register your location and hand you a bearer token.
This repository does not do that itself — it only talks to the API once it already has credentials.

If you'd like to run a community probe, reach out via [hello@sitealarm.app](mailto:hello@sitealarm.app)
or see the [self-hosted location documentation](https://docs.sitealarm.app/api/self-hosted-location.html)
for the full background on how probes work and how to get one set up. You'll come away with three
values:

- a **main URL** for the Sitealarm API
- a **location slug** identifying your probe
- a **bearer token** authenticating its requests — treat this like a password, it's only shown once

## Installation

Because this is a [Laravel Zero](https://laravel-zero.com) application, it's a plain PHP console app —
there's nothing to compile to run it. Pick whichever of the two fits your setup:

### Option A: Download a prebuilt binary

Grab the latest `probe` binary straight from this repository's
[Releases](https://github.com/zhylon/sitealarm-community-probe/releases) page:

```bash
curl -L -o probe https://github.com/zhylon/sitealarm-community-probe/releases/latest/download/probe
chmod +x probe
./probe list
```

That URL always resolves to the most recent release's asset, so it's safe to reuse in scripts (e.g. a
deploy step that re-downloads the probe on every update). No PHP project setup is required on the
target machine — just a PHP CLI binary available on the `$PATH`.

### Option B: Run from source

```bash
git clone https://github.com/zhylon/sitealarm-community-probe.git
cd sitealarm-community-probe
composer install --no-dev
```

Then invoke commands via `php probe ...`, as shown below.

## Configuration

Copy `.env.example` to `.env` and fill in the credentials from the [previous step](#getting-probe-credentials):

```bash
cp .env.example .env
```

```dotenv
PROBE_MAIN_URL=https://sitealarm.app/api/probe
PROBE_LOCATION_TOKEN=your-bearer-token
PROBE_LOCATION_SLUG=your-location-slug

CACHE_STORE=file
LOG_CHANNEL=stderr
```

`CACHE_STORE=file` matters: the probe re-verifies its credentials against the main API on every run and
caches that check for an hour, but only if the cache actually persists between runs. The default
in-memory driver doesn't survive past a single process, which — given the probe is invoked fresh every
minute by cron — would mean re-verifying on every single run. Leave it set to `file`.

`LOG_CHANNEL=stderr` keeps log output on stderr (visible in your cron/systemd logs) instead of writing
to `storage/logs/laravel.log` — simpler to collect, and it sidesteps `storage_path()` resolving inside
a compiled binary's (read-only) archive.

The `file` cache store above needs an actual writable path either way. By default it picks a directory
next to the binary when running as a compiled Phar (see `config/cache.php`), so `CACHE_STORE=file` works
out of the box whether you run from source or as a prebuilt binary — but if that default isn't writable
on your system, set `CACHE_PATH` in your `.env` to point it wherever you like.

Never commit your `.env` file or paste your bearer token anywhere public; it grants full access to
report results as your probe location. `.env` is already covered by `.gitignore`.

## Running the probe

Two commands do the actual work:

| Command | Purpose |
|---|---|
| `run:monitor` | Fetches the monitors assigned to this location, checks them, and reports results |
| `run:probe-heartbeat` | Sends a heartbeat so the main server knows this probe is still online |

Run them once to make sure everything is configured correctly:

```bash
php probe run:monitor
php probe run:probe-heartbeat
```

(If you're running a prebuilt binary instead, drop the `php` prefix: `./probe run:monitor`.)

Both commands are meant to run continuously, once a minute. Rather than scheduling them individually,
add a single cron entry that lets Laravel Zero's built-in scheduler dispatch both:

```cron
* * * * * cd /path/to/sitealarm-community-probe && php probe schedule:run >> /dev/null 2>&1
```

You can double-check what the scheduler will run with:

```bash
php probe schedule:list
```

## Building a standalone binary

If you'd rather distribute or deploy a single executable file instead of the full source tree, Laravel
Zero can compile one for you:

```bash
php probe app:build
```

This produces a self-contained `probe` binary under `builds/`, which is the same kind of artifact
published on the [Releases](https://github.com/zhylon/sitealarm-community-probe/releases) page.

## Contributing

Issues and pull requests are welcome. If you're contributing a code change, please run the test suite
and code style checks before opening a PR:

```bash
vendor/bin/pest
vendor/bin/pint
```

## Support

- Documentation: [docs.sitealarm.app](https://docs.sitealarm.app)
- Email: [hello@sitealarm.app](mailto:hello@sitealarm.app)

## License

This project is open-source software licensed under the [MIT license](https://opensource.org/licenses/MIT).
