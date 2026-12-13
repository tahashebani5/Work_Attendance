<?php

namespace App\Providers;

use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFour();

        // API documentation (Scramble at /docs/api, Swagger UI at /docs/swagger): open on a local
        // machine, otherwise only for admins signed in to the panel.
        Gate::define('viewApiDocs', fn (?User $user) => $user?->isAdmin() ?? false);

        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi) {
            $bearer = SecurityScheme::http('bearer')->as('token')
                ->setDescription('Token from POST /auth/login.');
            $device = SecurityScheme::apiKey('header', 'X-Device-Id')->as('device')
                ->setDescription('The phone id sent at login (device_uid). The phone must be approved by an admin.');
            $openApi->components->addSecurityScheme('token', $bearer);
            $openApi->components->addSecurityScheme('device', $device);
            // Every call needs both, except the ones marked @unauthenticated (login).
            $openApi->security = [new SecurityRequirement(['token' => [], 'device' => []])];
        });

        // A fresh disk volume (e.g. on Railway) starts empty: create Laravel's storage folders.
        foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            if (! is_dir(storage_path($dir))) {
                @mkdir(storage_path($dir), 0775, true);
            }
        }
    }
}
