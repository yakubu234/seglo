<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('expenses')) {
            return;
        }

        $columns = Schema::getColumnListing('expenses');
        Schema::table('expenses', function (Blueprint $table) use ($columns) {
            if (!in_array('reference_no', $columns, true)) {
                $table->string('reference_no', 55)->nullable();
            }
            if (!in_array('note', $columns, true)) {
                $table->string('note', 255)->nullable();
            }
        });
    }
};
