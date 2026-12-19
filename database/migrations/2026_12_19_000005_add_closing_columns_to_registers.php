<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The install schema for `registers` lacks the columns written when a register is closed
 * (RegisterController::close) and read by the Register / Z reports. Without them closing a
 * register fails and Report > Register Report crashes with "Unknown column
 * 'closing_balance_date_time'".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('registers')) {
            return;
        }

        Schema::table('registers', function (Blueprint $table) {
            if (! Schema::hasColumn('registers', 'closing_balance_date_time')) {
                $table->dateTime('closing_balance_date_time')->nullable()->after('opening_balance_date_time');
            }
            if (! Schema::hasColumn('registers', 'payment_methods_sale')) {
                $table->longText('payment_methods_sale')->nullable();
            }
            if (! Schema::hasColumn('registers', 'others_currency')) {
                $table->longText('others_currency')->nullable();
            }
        });

        // opening_details holds a JSON list of every payment method; 255 chars is too small.
        if (Schema::hasColumn('registers', 'opening_details')) {
            DB::statement('ALTER TABLE `registers` MODIFY `opening_details` TEXT NULL');
        }

        // Back-fill a closing time for registers that were closed before this column existed.
        DB::table('registers')
            ->where('register_status', 2)
            ->whereNull('closing_balance_date_time')
            ->update(['closing_balance_date_time' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('registers')) {
            return;
        }

        Schema::table('registers', function (Blueprint $table) {
            foreach (['closing_balance_date_time', 'payment_methods_sale', 'others_currency'] as $col) {
                if (Schema::hasColumn('registers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
