<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'ecommerce_featured_products' => [],
            'ecommerce_home_categories' => ['title', 'image'],
            'ecommerce_new_trends' => [],
            'ecommerce_popular_brands' => ['image'],
        ];

        foreach ($tables as $name => $extra) {
            if (!Schema::hasTable($name)) {
                continue;
            }

            $missing = array_diff(
                ['company_id', 'user_id', 'sort_id', 'status', 'del_status', ...$extra],
                Schema::getColumnListing($name)
            );
            if ($missing === []) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    match ($column) {
                        'company_id', 'user_id', 'sort_id' => $table->bigInteger($column)->nullable(),
                        'del_status' => $table->string($column, 24)->default('Live'),
                        default => $table->string($column)->nullable(),
                    };
                }
            });
        }
    }
};
