<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->string('image')->nullable();
            $table->boolean('sponsored')->default(false);
            $table->unsignedBigInteger('search_hits')->default(0);
            $table->timestamps();
            $table->index('category');
            $table->index('sponsored');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
