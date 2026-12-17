<?php

namespace App\Providers;

use App\Database\PostgresConnection;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stop at once on a time zone PHP doesn't know, rather than showing
        // every time in UTC without a word.
        $timezone = config('app.timezone');

        if (! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new InvalidArgumentException(
                "APP_TIMEZONE is set to \"{$timezone}\", which isn't a time zone name. Use a name such as America/Chicago or America/New_York."
            );
        }

        // Times passed into queries are converted to UTC (docs/decisions/0013).
        Connection::resolverFor('pgsql', fn ($pdo, $database, $prefix, $config) => new PostgresConnection($pdo, $database, $prefix, $config));
    }

    public function boot(): void
    {
        // Password rules for every account. Long passwords matter more than
        // symbols, and these accounts can see staff contact details.
        Password::defaults(fn () => Password::min(12)->letters()->numbers());
    }
}
