<?php

namespace App\Exceptions;

use Exception;

class ConfigException extends Exception
{
    public static function make($message): static
    {
        $docs = config('sitealarm.docs_url');
        $mail = config('sitealarm.hello_mail');

        return new static($message."\nFor more information please see the documentation at $docs or send an email to $mail");
    }
}
