<?php

namespace App\Providers;

use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Notifications\RecordBookingMail;
use App\Domains\Operations\Device;
use App\Domains\WaitingRoom\Listeners\SignalAppointmentChange;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();

        Auth::viaRequest('device', fn (Request $request): ?Device => Device::fromRequest($request));

        // A modulok hallgatóit az alapértelmezett felderítés (app/Listeners) nem látja.
        Event::listen(AppointmentChanged::class, SignalAppointmentChange::class);
        Event::listen(AppointmentChanged::class, RecordBookingMail::class);

        $this->configureRateLimits();
    }

    /**
     * A nyilvános végpontok nevesített korlátai a config('clinic.rate_limits') szerint percenként, és ahol van,
     * a config('clinic.rate_limits_daily') szerint naponta. A kulcs az IP-cím, IPv6-nál a /64 előtag, mert egy
     * előfizető jellemzően egy egész /64-et kap. A 429-es választ a közös magyar hibaoldal adja (resources/views/errors/page.blade.php).
     */
    protected function configureRateLimits(): void
    {
        foreach (config('clinic.rate_limits') as $name => $perMinute) {
            $perDay = config("clinic.rate_limits_daily.{$name}");

            RateLimiter::for($name, function (Request $request) use ($perMinute, $perDay): array {
                $client = self::clientKey((string) $request->ip());

                // A napi korlát saját kulcsot kap, különben a percenkéntivel közös számlálón osztozna.
                return $perDay === null
                    ? [Limit::perMinute($perMinute)->by($client)]
                    : [Limit::perMinute($perMinute)->by($client), Limit::perDay($perDay)->by('day:'.$client)];
            });
        }
    }

    /** Az IPv4-cím változatlanul, az IPv6-cím a /64 előtagjára vágva (a QR-számlálók is ezt használják). */
    public static function clientKey(string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            ? bin2hex(substr((string) inet_pton($ip), 0, 8)).'::/64'
            : $ip;
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Vite::useHotFile(config('app.vite_hot_file') ?: public_path('hot'));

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
