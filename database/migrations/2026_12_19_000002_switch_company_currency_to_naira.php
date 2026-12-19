<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Existing installs were created with the US dollar as the company currency.
 * Switch any company still on a dollar symbol/code to the Naira (₦).
 * (Code defaults were already changed; this fixes the stored settings.)
 */
return new class extends Migration
{
    private const DOLLAR_VALUES = ['$', 'US$', 'USD', 'usd', 'Usd', 'US Dollar', 'Dollar'];

    public function up(): void
    {
        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'currency')) {
            DB::table('companies')
                ->where(function ($q) {
                    $q->whereIn(DB::raw('TRIM(currency)'), self::DOLLAR_VALUES)
                      ->orWhereNull('currency')
                      ->orWhere('currency', '');
                })
                ->update(['currency' => '₦']);
        }
    }

    public function down(): void
    {
        // Not reversible: we cannot tell which companies were on $ before.
    }
};
