<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            // Movements made together, like all ingredients of one cocktail, share a change
            $table->string('change_id');
            $table->unsignedBigInteger('bar_id');
            $table->unsignedBigInteger('ingredient_id');
            $table->decimal('bottle_size_ml');
            $table->decimal('change_ml');
            // Empty when there was no stock of this bottle size before
            $table->decimal('previous_open_volume_ml')->nullable();
            $table->unsignedInteger('previous_sealed_count')->nullable();
            $table->string('source');
            $table->foreignId('cocktail_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['bar_id', 'change_id']);
            // Removing an ingredient from the bar inventory also removes its history
            $table->foreign(['bar_id', 'ingredient_id'])
                ->references(['bar_id', 'ingredient_id'])
                ->on('bar_ingredients')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
