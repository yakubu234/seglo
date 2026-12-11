<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pwa_settings')) {
            DB::table('pwa_settings')->whereRaw('LOWER(theme_color) = ?', ['#7367f0'])
                ->update(['theme_color' => '#087f82']);
            Schema::table('pwa_settings', function (Blueprint $table) {
                $table->string('theme_color', 20)->default('#087f82')->change();
            });
        }

        if (Schema::hasTable('ecommerce_settings') && Schema::hasColumn('ecommerce_settings', 'brand_color')) {
            DB::table('ecommerce_settings')->whereRaw('LOWER(brand_color) IN (?, ?)', ['#7367f0', '#0d9488'])
                ->update(['brand_color' => '#087f82']);
        }
    }
};
