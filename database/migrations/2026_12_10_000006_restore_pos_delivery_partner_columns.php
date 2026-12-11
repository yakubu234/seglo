<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'delivery_partners';
        if (!Schema::hasTable($name)) {
            return;
        }

        $existing = Schema::getColumnListing($name);
        Schema::table($name, function (Blueprint $table) use ($existing) {
            if (!in_array('del_status', $existing, true)) {
                $table->string('del_status', 24)->default('Live');
            }
            if (!in_array('active_status', $existing, true)) {
                $table->string('active_status',24)->default('Active');
            }
            if (!in_array('partner_name', $existing, true)) {
                $table->string('partner_name',55)->nullable();
            }
            if (!in_array('partner_code', $existing, true)) {
                $table->string('partner_code')->nullable();
            }
            if (!in_array('description', $existing, true)) {
                $table->longText('description')->nullable();
            }
        });
    }
};
