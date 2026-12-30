<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('barcode_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bar_id')->constrained()->onDelete('cascade');
            $table->foreignId('ingredient_id')->constrained()->onDelete('cascade');
            $table->string('barcode');
            $table->decimal('bottle_size_ml');
            $table->unique(['bar_id', 'barcode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barcode_products');
    }
};
