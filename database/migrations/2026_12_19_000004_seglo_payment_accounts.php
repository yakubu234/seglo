<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seglo POS payment accounts: Cash, Bank Transfer and POS Terminal.
 *
 * - Bank (Bank_Account) is re-enabled and renamed "Bank Transfer"
 *   (the previous migration had disabled it).
 * - "POS Terminal" (Card) is added.
 * - Paypal and Stripe are removed (soft-deleted, so old sales keep their references).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payment_methods') || !Schema::hasTable('companies')) {
            return;
        }

        $now = now();

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $methods = DB::table('payment_methods')->where('company_id', $companyId);

            // Remove Paypal and Stripe from the payment account list.
            (clone $methods)->whereIn('account_type', ['Paypal', 'Stripe'])
                ->update(['status' => 'Disable', 'del_status' => 'Deleted', 'updated_at' => $now]);

            // Only touch companies that already have payment accounts set up.
            if (!(clone $methods)->where('del_status', 'Live')->exists()) {
                continue;
            }

            // Bank Transfer: re-enable the existing bank account (renaming the seeded "Bank"), or create it.
            $bank = (clone $methods)->where('del_status', 'Live')->where('account_type', 'Bank_Account')->orderBy('id')->first();
            if ($bank) {
                DB::table('payment_methods')->where('id', $bank->id)->update([
                    'name' => $bank->name === 'Bank' ? 'Bank Transfer' : $bank->name,
                    'status' => 'Enable',
                    'updated_at' => $now,
                ]);
            } else {
                $this->createMethod($companyId, 'Bank Transfer', 'Bank_Account');
            }

            // POS Terminal (card payments through the POS machine).
            $terminalExists = (clone $methods)->where('del_status', 'Live')
                ->where(function ($q) {
                    $q->where('name', 'POS Terminal')->orWhere('account_type', 'Card');
                })->exists();
            if (!$terminalExists) {
                $this->createMethod($companyId, 'POS Terminal', 'Card');
            } else {
                (clone $methods)->where('del_status', 'Live')->where('name', 'POS Terminal')
                    ->update(['status' => 'Enable', 'updated_at' => $now]);
            }

            // Order: Cash, Bank Transfer, POS Terminal, then everything else.
            $order = ['Cash' => 1, 'Bank_Account' => 2, 'Card' => 3];
            foreach ($order as $type => $sort) {
                (clone $methods)->where('del_status', 'Live')->where('account_type', $type)
                    ->update(['sort_id' => $sort]);
            }
            (clone $methods)->where('del_status', 'Live')->whereNotIn('account_type', array_keys($order))
                ->update(['sort_id' => 10]);
        }
    }

    private function createMethod(int $companyId, string $name, string $accountType): void
    {
        $row = [
            'name' => $name,
            'account_type' => $accountType,
            'status' => 'Enable',
            'is_deletable' => 'No',
            'sort_id' => 0,
            'del_status' => 'Live',
            'company_id' => $companyId,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('payment_methods', 'current_balance')) {
            $row['current_balance'] = 0;
        }
        DB::table('payment_methods')->insert($row);
    }

    public function down(): void
    {
        // Data migration; not reversed.
    }
};
