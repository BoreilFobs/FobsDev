<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The quote form now asks what fixes the price: the client's activity, the main goal,
// questions that depend on the type of project, what content exists, and a budget bracket in FCFA.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->string('activity')->nullable()->after('country');
            $table->string('goal')->nullable()->after('project_type');
            $table->string('products')->nullable();
            $table->json('payments')->nullable();
            $table->string('platforms')->nullable();
            $table->text('user_roles')->nullable();
            $table->text('site_issues')->nullable();
            $table->boolean('need_photos')->default(false)->after('need_content_writing');
            $table->string('maintenance')->nullable();
            $table->string('budget')->nullable()->after('need_hosting');
        });

        // budgets used to be typed in euros: keep them as the matching bracket
        foreach (DB::table('quotes')->whereNotNull('budget_range')->get(['id', 'budget_range']) as $quote) {
            $fcfa = $quote->budget_range * 655.957;
            DB::table('quotes')->where('id', $quote->id)->update(['budget' => match (true) {
                $fcfa < 100000 => 'moins_100k',
                $fcfa < 250000 => '100k_250k',
                $fcfa < 500000 => '250k_500k',
                $fcfa < 1000000 => '500k_1m',
                default => 'plus_1m',
            }]);
        }

        Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn('budget_range'));
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->decimal('budget_range', 10, 2)->nullable();
            $table->dropColumn(['activity', 'goal', 'products', 'payments', 'platforms', 'user_roles', 'site_issues', 'need_photos', 'maintenance', 'budget']);
        });
    }
};
