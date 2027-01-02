<?php

namespace App\Providers;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\Capability;
use App\Models\User;
use App\Support\AuditContext;
use App\Support\Monitors\AddressResolver;
use App\Support\Monitors\CertificateReader;
use App\Support\Monitors\DnsResolver;
use App\Support\Monitors\StreamCertificateReader;
use App\Support\Monitors\SystemAddressResolver;
use App\Support\Monitors\SystemDnsResolver;
use App\Support\SettingsStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(AuditContext::class);
        $this->app->scoped(SettingsStore::class);
        $this->app->scoped(TimelineWriter::class);

        // Monitors read certificates and DNS, and find the addresses they may connect to,
        // through these, so tests can stand in for the network.
        $this->app->bind(CertificateReader::class, StreamCertificateReader::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->bind(AddressResolver::class, SystemAddressResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('view-attendance', fn (User $user): bool => $user->canViewAttendance());
        Gate::define('manage-attendance', fn (User $user): bool => $user->hasCapability(Capability::TeamManage));
        Gate::define('manage-attendance-codes', fn (User $user): bool => $user->hasCapability(Capability::TeamManage));
        Gate::define('view-salaries', fn (User $user): bool => $user->canViewSalaries());
        Gate::define('view-audit-log', fn (User $user): bool => $user->hasCapability(Capability::AuditView));
        Gate::define('view-dev-tools', fn (User $user): bool => $user->hasCapability(Capability::SettingsManage));
        Gate::define('view-forecast', fn (User $user): bool => $user->hasCapability(Capability::ForecastView));
        Gate::define('view-reports', fn (User $user): bool => $user->hasCapability(Capability::MoneyView));
        Gate::define('view-billing', fn (User $user): bool => $user->hasCapability(Capability::BillingView));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
