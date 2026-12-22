<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The WhatsApp assistant: whether it talks to this lead, the question it is waiting on from the owner, and the lead's labels.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('assistant')->default(false);
            $table->text('assistant_question')->nullable();
            $table->string('assistant_question_id')->nullable()->index();
            $table->timestamp('assistant_asked_at')->nullable();
            $table->json('tags')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['assistant_question_id']);
            $table->dropColumn(['assistant', 'assistant_question', 'assistant_question_id', 'assistant_asked_at', 'tags']);
        });
    }
};
