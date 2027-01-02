<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            // The ingredient was not on the bar shelf before, so undo takes it off again
            $table->boolean('added_to_shelf')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('added_to_shelf');
        });
    }
};
