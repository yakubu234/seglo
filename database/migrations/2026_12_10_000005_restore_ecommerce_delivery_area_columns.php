<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'ecommerce_delivery_areas';
        if (!Schema::hasTable($name)) {
            return;
        }

        $missing = array_diff(['user_id', 'description', 'status', 'del_status'], Schema::getColumnListing($name));
        Schema::table($name, function (Blueprint $table) use ($missing) {
            foreach ($missing as $column) {
                match ($column) {
                    'user_id' => $table->bigInteger($column)->nullable(),
                    'description' => $table->longText($column)->nullable(),
                    'status' => $table->string($column)->nullable(),
                    'del_status' => $table->string($column, 24)->default('Live'),
                };
            }
        });
    }
};
