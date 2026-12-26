<?php

namespace App\Providers;

use App\Models\Assessment;
use App\Models\AssessmentApplication;
use App\Models\Classroom;
use App\Policies\AssessmentApplicationPolicy;
use App\Policies\AssessmentPolicy;
use App\Policies\ClassroomPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        Gate::policy(Classroom::class, ClassroomPolicy::class);
        Gate::policy(Assessment::class, AssessmentPolicy::class);
        Gate::policy(AssessmentApplication::class, AssessmentApplicationPolicy::class);

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        // Generous because a whole school usually shares one IP address.
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(600)->by($request->ip()));
    }
}
