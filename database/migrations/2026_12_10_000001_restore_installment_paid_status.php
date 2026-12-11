<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('installment_sale_details') || Schema::hasColumn('installment_sale_details', 'paid_status')) {
            return;
        }

        Schema::table('installment_sale_details', function (Blueprint $table) {
            $table->enum('paid_status', ['Unpaid', 'Paid', 'Partial'])->default('Unpaid');
        });

        DB::table('installment_sale_details')->where('paid_amount', '>', 0)->update([
            'paid_status' => DB::raw("CASE WHEN amount IS NOT NULL AND paid_amount >= amount THEN 'Paid' ELSE 'Partial' END"),
        ]);
    }
};
