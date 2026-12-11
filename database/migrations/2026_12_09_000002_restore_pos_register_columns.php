<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('multiple_currencies') && !Schema::hasColumn('multiple_currencies', 'conversion_rate')) {
            Schema::table('multiple_currencies', function (Blueprint $table) {
                $table->decimal('conversion_rate', 20, 6)->nullable();
            });
        }

        if (Schema::hasTable('payment_methods') && !Schema::hasColumn('payment_methods', 'current_balance')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                $table->decimal('current_balance', 20, 6)->default(0);
            });
        }

        if (Schema::hasTable('printers') && !Schema::hasColumn('printers', 'title')) {
            Schema::table('printers', function (Blueprint $table) {
                $table->string('title')->nullable();
            });
        }

        if (Schema::hasTable('items')) {
            DB::table('items')->where('code', 'like', 'BL-DEMO-%')->whereNull('parent_id')->update(['parent_id' => 0]);
        }
    }
};
