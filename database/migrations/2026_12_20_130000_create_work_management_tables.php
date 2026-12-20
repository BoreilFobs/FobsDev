<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Journal, tasks, client projects, payments and the books. */
return new class extends Migration
{
    public function up(): void
    {
        // a message or a quote can become a lead, and those have no map
        Schema::table('leads', function (Blueprint $table) {
            $table->string('maps_link')->nullable()->change();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');               // a lead, a quote or a project
            $table->string('type', 20);              // Activity::TYPES
            $table->text('body')->nullable();
            $table->dateTime('happened_at');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('notes')->nullable();                 // the description
            $table->string('status', 20)->default('a_faire');  // a_faire, en_cours, en_revue, bloque, fait
            $table->string('priority', 20)->default('normale');
            $table->string('type', 20)->default('tache');      // tache, fonctionnalite, bug, amelioration, contenu
            $table->decimal('estimate', 6, 2)->nullable();     // hours
            $table->json('checklist')->nullable();             // [{text, done}]
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();          // set when the status becomes "fait"
            $table->nullableMorphs('subject');
            $table->string('source', 20)->nullable(); // 'ia' when an assistant added it
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('client_name')->nullable(); // empty for an internal project (FobsSMS, FobsIQ…)
            $table->string('client_email')->nullable();
            $table->string('client_phone')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2)->default(0);  // agreed price
            $table->string('status', 20)->default('en_cours');
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // a sprint is a stretch of work on a project, with a goal; its tasks show as a board by status
        Schema::create('sprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('goal')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('sprint_id')->nullable()->after('subject_id')->constrained()->nullOnDelete(); // null = backlog
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique();     // receipt number, R-2026-001
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('method', 30);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->string('category', 30);
            $table->decimal('amount', 12, 2);
            $table->string('frequency', 10);            // jour, semaine, mois, an
            $table->date('next_on');                    // next day an expense is written
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->string('category', 30);
            $table->decimal('amount', 12, 2);
            $table->date('spent_on');
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recurring_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index('spent_on');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('recurring_expenses');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('sprints');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('activities');
        // leads.maps_link stays nullable: rows without a map may exist by then
    }
};
