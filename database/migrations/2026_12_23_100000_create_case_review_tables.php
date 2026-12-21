<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who may record case reviews and improvement plans: only people an admin granted (docs/adr/0009).
        Schema::create('case_reviewers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The pharmacists' verdict on one case of one KPI. The case is named by its VN/AN only: no HN, no patient name.
        // A verdict never changes a KPI figure (CONTEXT.md: ผลการทบทวนเคส).
        Schema::create('case_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('kpi_code', 10);
            $table->string('case_key', 30);                 // VN (OPD) or AN (IPD)
            $table->string('result', 20);                   // reasonable | unreasonable | miscoded
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['kpi_code', 'case_key']);
        });

        // What the meeting decided to do about a KPI (CONTEXT.md: แผนแก้ไข). Never deleted; a plan is closed by its status.
        Schema::create('improvement_plans', function (Blueprint $table) {
            $table->id();
            $table->string('kpi_code', 10)->index();
            $table->text('problem');
            $table->text('action');
            $table->string('owner', 120);
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('doing'); // doing | done | cancelled
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('improvement_plans');
        Schema::dropIfExists('case_reviews');
        Schema::dropIfExists('case_reviewers');
    }
};
