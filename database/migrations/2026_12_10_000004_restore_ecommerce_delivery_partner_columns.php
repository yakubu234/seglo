<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'ecommerce_delivery_partners';
        if (!Schema::hasTable($name)) {
            return;
        }

        $existing = Schema::getColumnListing($name);
        Schema::table($name, function (Blueprint $table) use ($existing) {
            if (!in_array('company_id', $existing, true)) {
                $table->bigInteger('company_id')->nullable();
            }
            if (!in_array('user_id', $existing, true)) {
                $table->bigInteger('user_id')->nullable();
            }
            if (!in_array('name', $existing, true)) {
                $table->string('name', 150)->nullable();
            }
            if (!in_array('description', $existing, true)) {
                $table->longText('description')->nullable();
            }
            if (!in_array('status', $existing, true)) {
                $table->string('status')->nullable();
            }
            if (!in_array('del_status', $existing, true)) {
                $table->string('del_status', 24)->default('Live');
            }
        });
    }
};
