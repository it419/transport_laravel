<?php

namespace App\Providers;

use App\Auth\MenuPermission;
use App\Auth\Sso\SsoToken;
use App\Auth\StaffUserProvider;
use App\Integrations\WhatsApp\UltramsgClient;
use App\Integrations\WhatsApp\WhatsAppClient;
use App\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(MenuPermission::class);
        $this->app->scoped(\App\Shell\LegacyMenu::class);
        $this->app->scoped(\App\Shell\Launcher::class);
        $this->app->scoped(\App\Services\Gps\GpsDevices::class);
        $this->app->scoped(\App\Services\Maps\GoogleBudget::class); // Google calls per request, shared (review C1) // the device list is read once per request (review I3)

        $this->app->singleton(SsoToken::class, fn () => new SsoToken(
            (string) config('legacy.sso.secret'),
            (int) config('legacy.sso.ttl', 60),
        ));

        $this->app->singleton(WhatsAppClient::class, fn () => new UltramsgClient(
            (string) config('services.whatsapp.instance_id'),
            (string) config('services.whatsapp.token'),
        ));

        $this->app->singleton(\App\Integrations\SurePass\SurePassClient::class, fn () => new \App\Integrations\SurePass\SurePassClient(
            config('services.surepass.token'),
        ));

        $this->app->singleton(\App\Integrations\SendGrid\SendGridClient::class, fn () => new \App\Integrations\SendGrid\SendGridClient(
            config('services.sendgrid.key'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('staff', fn () => new StaffUserProvider());

        // Same answer as CI3's CommonModel::accessauth($menu).
        // Gate::authorize('menu', 'slug') like CI3's accessauth, or Gate::authorize('menu', ['slug', <management_type_id>])
        // for a slug several modules share (see MenuPermission::allowsInGroup).
        Gate::define('menu', function (Staff $user, string $menu, ?int $group = null): bool {
            $permissions = app(MenuPermission::class);

            return $group === null
                ? $permissions->allows((int) $user->getAuthIdentifier(), $user->legacyRoleId(), $menu)
                : $permissions->allowsInGroup((int) $user->getAuthIdentifier(), $user->legacyRoleId(), $menu, $group);
        });

        // Production does not start with uploads in a folder the web server serves (security review S5).
        \App\Support\UploadExposure::guard();
    }
}
