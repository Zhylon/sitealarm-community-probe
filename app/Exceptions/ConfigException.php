<?php

namespace App\Exceptions;

use Exception;

/**
 * Raised for anything wrong with the probe's own setup: missing/invalid
 * PROBE_* configuration, or the main Sitealarm API rejecting/failing to
 * verify this probe's credentials. Never raised for a monitored site being
 * down - that's a normal check result, not a configuration error.
 */
class ConfigException extends Exception
{
    /**
     * Builds a ConfigException, appending a pointer to the docs and
     * support email (config/sitealarm.php) so the message printed to the
     * probe operator is always actionable on its own.
     *
     * @param  string  $message  Short description of what's wrong.
     */
    public static function make(string $message): static
    {
        $docs = config('sitealarm.docs_url');
        $mail = config('sitealarm.hello_mail');

        return new static($message."\nFor more information please see the documentation at $docs or send an email to $mail");
    }
}
