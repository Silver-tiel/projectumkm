<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sales_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->date('sold_on');
            $table->decimal('quantity', 16, 3);
            $table->decimal('unit_price', 16, 2);
            $table->decimal('unit_cost', 16, 2);
            $table->boolean('is_paid')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'sold_on']);
            $table->index(['business_id', 'sold_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales_records');
    }
};
