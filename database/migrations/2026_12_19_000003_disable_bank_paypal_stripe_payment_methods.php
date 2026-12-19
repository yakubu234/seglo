<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seglo POS only takes Cash: disable the seeded Bank, PayPal and Stripe payment methods.
 * They are disabled (not deleted) so existing sales and reports that reference them keep working.
 */
return new class extends Migration
{
    private const ACCOUNT_TYPES = ['Bank_Account', 'Paypal', 'Stripe'];

    public function up(): void
    {
        if (!Schema::hasTable('payment_methods')) {
            return;
        }

        $disabledIds = DB::table('payment_methods')
            ->whereIn('account_type', self::ACCOUNT_TYPES)
            ->pluck('id');

        DB::table('payment_methods')
            ->whereIn('id', $disabledIds)
            ->update(['status' => 'Disable', 'updated_at' => now()]);

        // A company whose default POS payment was one of these falls back to its Cash method.
        if ($disabledIds->isNotEmpty() && Schema::hasColumn('companies', 'default_payment')) {
            foreach (DB::table('companies')->whereIn('default_payment', $disabledIds)->get(['id']) as $company) {
                $cashId = DB::table('payment_methods')
                    ->where('company_id', $company->id)
                    ->where('account_type', 'Cash')
                    ->where('del_status', 'Live')
                    ->orderBy('id')
                    ->value('id');
                DB::table('companies')->where('id', $company->id)->update(['default_payment' => $cashId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_methods')) {
            DB::table('payment_methods')
                ->whereIn('account_type', self::ACCOUNT_TYPES)
                ->update(['status' => 'Enable', 'updated_at' => now()]);
        }
    }
};
