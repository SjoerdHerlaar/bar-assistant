<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('scale_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bar_id')->unique()->constrained()->onDelete('cascade');
            $table->timestamp('last_seen_at');
            // Empty until the unit sends its first reading
            $table->string('last_barcode')->nullable();
            $table->decimal('last_weight_g')->nullable();
            $table->timestamp('last_reading_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scale_units');
    }
};
