<?php

namespace App\Providers;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Task;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        // the admin's settings, read in one query per request or queued job
        $this->app->scoped('settings', fn () => \App\Models\Setting::pluck('value', 'key')->all());
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        // short names in the journal and task tables, so renaming a class never orphans rows
        Relation::morphMap(['lead' => Lead::class, 'quote' => Quote::class, 'project' => Project::class]);
        // The admin is in French whatever APP_LOCALE says: "il y a 3 minutes", not "3 minutes ago"
        if (request()->is('dashboard', 'dashboard/*')) {
            Carbon::setLocale('fr');
        }

        // Counts shown beside the admin menu items
        View::composer('dashboard.layout', function ($view) {
            $view->with('navCounts', [
                'today' => Task::dueBy(today())->count() + Lead::needsFollowUp()->count(),
                'tasks' => Task::dueBy(today())->count(),
                'leads' => Lead::needsFollowUp()->count(),
                'quotes' => Quote::where('status', 'nouveau')->count(),
                'contacts' => Contact::important()->where('status', 'nouveau')->count(),
                'assistant' => Lead::whereNotNull('assistant_question')->count(),
            ]);
        });
    }
}
