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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('unit', 20);
            $table->decimal('cost_price', 16, 2);
            $table->decimal('selling_price', 16, 2);
            $table->decimal('opening_stock', 16, 3)->default(0);
            $table->decimal('in_transit_quantity', 16, 3)->default(0);
            $table->unsignedSmallInteger('in_transit_days')->nullable();
            $table->unsignedSmallInteger('lead_time_days');
            $table->decimal('safety_stock', 16, 3)->default(0);
            $table->unsignedSmallInteger('order_interval_days')->default(7);
            $table->decimal('pack_size', 16, 3)->default(1);
            $table->date('prices_as_of');
            $table->timestamps();

            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'prices_as_of']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
