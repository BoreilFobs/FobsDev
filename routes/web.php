<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PortfolioItemController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SprintController;
use App\Http\Controllers\TaskController;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/en', [HomeController::class, 'index'])->name('home.en');

// Quote Request Routes (Public)
Route::get('/devis', [QuoteController::class, 'create'])->name('quote.create');
Route::post('/devis', [QuoteController::class, 'store'])->name('quote.store');
Route::get('/devis/success', [QuoteController::class, 'success'])->name('quote.success');

// Contact Form (Public) - Pour le formulaire du portfolio
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.store');

// Dynamic portfolio detail pages
Route::get('/{slug}', function ($slug) {
    // hidden projects (Masqué in the dashboard) stay off the public site
    $portfolioItem = \App\Models\PortfolioItem::active()->where('slug', $slug)->firstOrFail();
    return view('portfolio.show', compact('portfolioItem'));
})->where('slug', '^(?!admin|dashboard|devis|contact|en$).*$')->name('portfolio.show');

// Dashboard Authentication Routes
Route::get('/admin/login', [DashboardController::class, 'login'])->name('login');
Route::post('/admin/login', [DashboardController::class, 'authenticate'])->name('admin.authenticate');
Route::post('/admin/logout', [DashboardController::class, 'logout'])->name('admin.logout');

// Protected Dashboard Routes
Route::middleware(['auth'])->prefix('dashboard')->group(function () {
    Route::get('acces-ia', [App\Http\Controllers\McpController::class, 'settings'])->name('dashboard.ai');
    Route::post('acces-ia', [App\Http\Controllers\McpController::class, 'generate'])->name('dashboard.ai.generate');
    Route::delete('acces-ia', [App\Http\Controllers\McpController::class, 'revoke'])->name('dashboard.ai.revoke');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard.index');
    
    // Portfolio Management
    Route::resource('portfolio', PortfolioItemController::class)->names([
        'index' => 'dashboard.portfolio.index',
        'create' => 'dashboard.portfolio.create',
        'store' => 'dashboard.portfolio.store',
        'show' => 'dashboard.portfolio.show',
        'edit' => 'dashboard.portfolio.edit',
        'update' => 'dashboard.portfolio.update',
        'destroy' => 'dashboard.portfolio.destroy',
    ]);
    
    // Portfolio Gallery Image Management
    Route::delete('/portfolio/{portfolio}/gallery/{index}', [PortfolioItemController::class, 'deleteGalleryImage'])
        ->name('dashboard.portfolio.deleteGalleryImage');
    Route::post('/portfolio/{portfolio}/gallery/reorder', [PortfolioItemController::class, 'reorderGallery'])
        ->name('dashboard.portfolio.reorderGallery');
    
    // Quote Management
    Route::get('/quotes', [QuoteController::class, 'index'])->name('dashboard.quotes.index');
    Route::get('/quotes/{quote}', [QuoteController::class, 'show'])->name('dashboard.quotes.show');
    Route::patch('/quotes/{quote}/status', [QuoteController::class, 'updateStatus'])->name('dashboard.quotes.updateStatus');
    Route::delete('/quotes/{quote}', [QuoteController::class, 'destroy'])->name('dashboard.quotes.destroy');
    
    // Contact Management
    Route::get('/contacts', [ContactController::class, 'index'])->name('dashboard.contacts.index');
    Route::delete('/contacts/non-importants', [ContactController::class, 'destroyOther'])->name('dashboard.contacts.destroyOther');
    Route::patch('/contacts/{contact}/repondu', [ContactController::class, 'replied'])->name('dashboard.contacts.replied');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('dashboard.contacts.show');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('dashboard.contacts.destroy');
    
    // Lead Management
    Route::get('/leads/tableau', [LeadController::class, 'board'])->name('dashboard.leads.board');
    Route::resource('leads', LeadController::class)->names([
        'index' => 'dashboard.leads.index',
        'create' => 'dashboard.leads.create',
        'store' => 'dashboard.leads.store',
        'show' => 'dashboard.leads.show',
        'edit' => 'dashboard.leads.edit',
        'update' => 'dashboard.leads.update',
        'destroy' => 'dashboard.leads.destroy',
    ]);
    Route::patch('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('dashboard.leads.updateStatus');
    Route::post('/leads/bulk-update', [LeadController::class, 'bulkUpdate'])->name('dashboard.leads.bulkUpdate');
    Route::post('/leads/{lead}/whatsapp', [App\Http\Controllers\WhatsAppController::class, 'send'])->name('dashboard.leads.whatsapp');
    Route::post('/leads/{lead}/whatsapp/ia', [App\Http\Controllers\WhatsAppController::class, 'draft'])->name('dashboard.leads.whatsappDraft');

    // WhatsApp prospection (merged from the old whatsauto app)
    Route::get('/whatsapp', [App\Http\Controllers\WhatsAppController::class, 'index'])->name('dashboard.whatsapp');
    Route::get('/whatsapp/etat', [App\Http\Controllers\WhatsAppController::class, 'state'])->name('dashboard.whatsapp.state');
    Route::get('/whatsapp/suivi', [App\Http\Controllers\WhatsAppController::class, 'live'])->name('dashboard.whatsapp.live');
    Route::delete('/whatsapp/telephone', [App\Http\Controllers\WhatsAppController::class, 'unlink'])->name('dashboard.whatsapp.unlink');
    Route::put('/whatsapp/modeles/{category}', [App\Http\Controllers\WhatsAppController::class, 'template'])->name('dashboard.whatsapp.template');
    Route::post('/whatsapp/envois', [App\Http\Controllers\WhatsAppController::class, 'batch'])->name('dashboard.whatsapp.batch');
    Route::get('/conversations', [App\Http\Controllers\WhatsAppController::class, 'conversations'])->name('dashboard.conversations');
    Route::get('/assistant', [App\Http\Controllers\WhatsAppController::class, 'assistantPage'])->name('dashboard.assistant');
    Route::put('/assistant', [App\Http\Controllers\WhatsAppController::class, 'assistant'])->name('dashboard.assistant.update');
    Route::patch('/leads/{lead}/assistant', [App\Http\Controllers\WhatsAppController::class, 'assistantLead'])->name('dashboard.leads.assistant');
    Route::patch('/leads/{lead}/tags', [App\Http\Controllers\LeadController::class, 'tags'])->name('dashboard.leads.tags');
    
    // Push Notification Management
    Route::get('/notifications', function() {
        return view('dashboard.notifications');
    })->name('dashboard.notifications');
    Route::post('/notifications/register-device', [App\Http\Controllers\NotificationController::class, 'registerDevice'])
        ->name('dashboard.notifications.register');
    Route::post('/notifications/unregister-device', [App\Http\Controllers\NotificationController::class, 'unregisterDevice'])
        ->name('dashboard.notifications.unregister');
    // Tasks, journal, client projects, the books
    Route::get('/taches', [TaskController::class, 'index'])->name('dashboard.tasks.index');
    Route::get('/taches/nouvelle', [TaskController::class, 'create'])->name('dashboard.tasks.create');
    Route::get('/taches/{task}', [TaskController::class, 'show'])->whereNumber('task')->name('dashboard.tasks.show');
    Route::put('/taches/{task}/sous-taches', [TaskController::class, 'checklist'])->name('dashboard.tasks.checklist');
    Route::post('/projets/{project}/sprints', [SprintController::class, 'store'])->name('dashboard.sprints.store');
    Route::put('/sprints/{sprint}', [SprintController::class, 'update'])->name('dashboard.sprints.update');
    Route::patch('/sprints/{sprint}/clore', [SprintController::class, 'close'])->name('dashboard.sprints.close');
    Route::delete('/sprints/{sprint}', [SprintController::class, 'destroy'])->name('dashboard.sprints.destroy');
    Route::get('/taches/{groupe}', [TaskController::class, 'group'])->where('groupe', '(projet|prospect|devis)-\d+|sans-projet')->name('dashboard.tasks.group');
    Route::post('/taches', [TaskController::class, 'store'])->name('dashboard.tasks.store');
    Route::put('/taches/{task}', [TaskController::class, 'update'])->name('dashboard.tasks.update');
    Route::patch('/taches/{task}/fait', [TaskController::class, 'toggle'])->name('dashboard.tasks.toggle');
    Route::delete('/taches/{task}', [TaskController::class, 'destroy'])->name('dashboard.tasks.destroy');

    Route::post('/journal/{type}/{id}', [ActivityController::class, 'store'])->whereIn('type', ['lead', 'quote', 'project'])->whereNumber('id')->name('dashboard.activities.store');
    Route::delete('/journal/{activity}', [ActivityController::class, 'destroy'])->name('dashboard.activities.destroy');

    Route::resource('projets', ProjectController::class)->parameters(['projets' => 'project'])->names('dashboard.projects');
    Route::post('/projets/{project}/paiements', [ProjectController::class, 'storePayment'])->name('dashboard.payments.store');
    Route::delete('/paiements/{payment}', [ProjectController::class, 'destroyPayment'])->name('dashboard.payments.destroy');
    Route::get('/paiements/{payment}/recu', [ProjectController::class, 'receipt'])->name('dashboard.payments.receipt');

    Route::get('/comptabilite', [AccountingController::class, 'index'])->name('dashboard.accounting.index');
    Route::post('/comptabilite/depenses', [AccountingController::class, 'storeExpense'])->name('dashboard.expenses.store');
    Route::put('/comptabilite/depenses/{expense}', [AccountingController::class, 'updateExpense'])->name('dashboard.expenses.update');
    Route::delete('/comptabilite/depenses/{expense}', [AccountingController::class, 'destroyExpense'])->name('dashboard.expenses.destroy');
    Route::post('/comptabilite/recurrentes', [AccountingController::class, 'storeRecurring'])->name('dashboard.recurring.store');
    Route::patch('/comptabilite/recurrentes/{recurring}', [AccountingController::class, 'toggleRecurring'])->name('dashboard.recurring.toggle');
    Route::delete('/comptabilite/recurrentes/{recurring}', [AccountingController::class, 'destroyRecurring'])->name('dashboard.recurring.destroy');
    Route::put('/comptabilite/devise', [AccountingController::class, 'currency'])->name('dashboard.accounting.currency');

    Route::post('/notifications/test', [App\Http\Controllers\NotificationController::class, 'testNotification'])
        ->name('dashboard.notifications.test');
});
