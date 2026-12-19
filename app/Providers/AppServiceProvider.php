<?php

namespace App\Providers;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Quote;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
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
        Paginator::useBootstrapFive();
        // The admin is in French whatever APP_LOCALE says: "il y a 3 minutes", not "3 minutes ago"
        if (request()->is('dashboard', 'dashboard/*')) {
            Carbon::setLocale('fr');
        }

        // Counts shown beside the admin menu items
        View::composer('dashboard.layout', function ($view) {
            $view->with('navCounts', [
                'leads' => Lead::needsFollowUp()->count(),
                'quotes' => Quote::where('status', 'nouveau')->count(),
                'contacts' => Contact::where('status', 'nouveau')->count(),
            ]);
        });
    }
}
