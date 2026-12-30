<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('bar_ingredient_stock', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bar_id');
            $table->unsignedBigInteger('ingredient_id');
            $table->decimal('bottle_size_ml');
            $table->decimal('open_volume_ml');
            $table->unsignedInteger('sealed_count')->default(0);
            $table->unique(['bar_id', 'ingredient_id', 'bottle_size_ml']);
            // Removing an ingredient from the bar inventory also removes its stock
            $table->foreign(['bar_id', 'ingredient_id'])
                ->references(['bar_id', 'ingredient_id'])
                ->on('bar_ingredients')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_ingredient_stock');
    }
};
