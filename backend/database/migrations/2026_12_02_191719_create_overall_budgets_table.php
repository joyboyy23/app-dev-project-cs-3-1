<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overall_budgets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->bigInteger('limit_cents');
            $table->timestamps();

            $table->unique(['user_id', 'month']);
        });

        DB::statement('ALTER TABLE overall_budgets ADD CONSTRAINT overall_budgets_month_day_check CHECK (EXTRACT(DAY FROM month) = 1)');
        DB::statement('ALTER TABLE overall_budgets ADD CONSTRAINT overall_budgets_limit_cents_check CHECK (limit_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('overall_budgets');
    }
};
