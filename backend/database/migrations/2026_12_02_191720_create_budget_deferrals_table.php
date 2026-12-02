<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_deferrals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('from_month');
            $table->date('to_month');
            $table->bigInteger('amount_cents');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'to_month']);
            $table->index(['user_id', 'from_month']);
        });

        DB::statement('ALTER TABLE budget_deferrals ADD CONSTRAINT budget_deferrals_from_month_day_check CHECK (EXTRACT(DAY FROM from_month) = 1)');
        DB::statement('ALTER TABLE budget_deferrals ADD CONSTRAINT budget_deferrals_to_month_day_check CHECK (EXTRACT(DAY FROM to_month) = 1)');
        DB::statement('ALTER TABLE budget_deferrals ADD CONSTRAINT budget_deferrals_amount_cents_check CHECK (amount_cents > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_deferrals');
    }
};
