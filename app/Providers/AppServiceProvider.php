<?php

namespace App\Providers;

use App\Support\DateDisplay;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // "php artisan serve" passes on only a few environment variables. Without these, PHP on Windows can't find its
        // temporary folder and every file upload fails.
        ServeCommand::$passthroughVariables = array_values(array_unique([...ServeCommand::$passthroughVariables, 'TEMP', 'TMP']));

        // $date->display('M j · g:i A') is format() in the viewer's own date and time format (Profile).
        foreach ([Carbon::class, CarbonImmutable::class] as $class) {
            $class::macro('display', function (string $pattern): string {
                /** @var \Carbon\CarbonInterface $this */
                return $this->format(DateDisplay::pattern($pattern));
            });
        }
    }
}
