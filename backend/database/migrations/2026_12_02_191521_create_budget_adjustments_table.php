<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('budget_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->foreignUuid('from_category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignUuid('to_category_id')->constrained('categories')->cascadeOnDelete();
            $table->bigInteger('amount_cents');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'month']);
        });

        DB::statement('ALTER TABLE budget_adjustments ADD CONSTRAINT budget_adjustments_month_day_check CHECK (EXTRACT(DAY FROM month) = 1)');
        DB::statement('ALTER TABLE budget_adjustments ADD CONSTRAINT budget_adjustments_amount_cents_check CHECK (amount_cents > 0)');
        DB::statement('ALTER TABLE budget_adjustments ADD CONSTRAINT budget_adjustments_categories_differ_check CHECK (from_category_id <> to_category_id)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budget_adjustments');
    }
};
