<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('incomes')) {
            return;
        }

        $columns = Schema::getColumnListing('incomes');
        Schema::table('incomes', function (Blueprint $table) use ($columns) {
            if (!in_array('reference_no', $columns, true)) {
                $table->string('reference_no', 55)->nullable();
            }
            if (!in_array('note', $columns, true)) {
                $table->string('note', 255)->nullable();
            }
        });
    }
};
