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
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('business_type', 80);
            $table->string('regency_city', 80);
            $table->string('district', 80);
            $table->string('competitive_advantage', 255)->nullable();
            $table->string('buyer_type', 120)->nullable();
            $table->decimal('initial_capital', 16, 2)->default(0);
            $table->unsignedSmallInteger('overstock_days')->default(30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
