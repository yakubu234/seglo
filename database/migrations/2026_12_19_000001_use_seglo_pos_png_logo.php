<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Point companies still using a default logo (the old vendor logo or the interim
 * seglo-pos.svg) at the official Seglo POS logo. Custom uploaded logos are left alone.
 */
return new class extends Migration
{
    private const DEFAULT_LOGOS = ['initial-logo.png', 'seglo-pos.svg'];
    private const NEW_LOGO = 'seglo-pos.png';

    public function up(): void
    {
        if (!Schema::hasTable('companies') || !Schema::hasColumn('companies', 'white_label')) {
            return;
        }

        DB::table('companies')->whereNotNull('white_label')->chunkById(100, function ($companies) {
            foreach ($companies as $company) {
                $label = json_decode($company->white_label, true);
                if (!is_array($label)) {
                    continue;
                }

                $logo = $label['site_logo'] ?? null;
                if ($logo === null || $logo === '' || in_array($logo, self::DEFAULT_LOGOS, true)) {
                    $label['site_logo'] = self::NEW_LOGO;
                    DB::table('companies')->where('id', $company->id)
                        ->update(['white_label' => json_encode($label, JSON_THROW_ON_ERROR)]);
                }
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('companies') || !Schema::hasColumn('companies', 'white_label')) {
            return;
        }

        DB::table('companies')->whereNotNull('white_label')->chunkById(100, function ($companies) {
            foreach ($companies as $company) {
                $label = json_decode($company->white_label, true);
                if (is_array($label) && ($label['site_logo'] ?? null) === self::NEW_LOGO) {
                    $label['site_logo'] = 'seglo-pos.svg';
                    DB::table('companies')->where('id', $company->id)
                        ->update(['white_label' => json_encode($label, JSON_THROW_ON_ERROR)]);
                }
            }
        });
    }
};
