<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'white_label')) {
            DB::table('companies')->whereNotNull('white_label')->chunkById(100, function ($companies) {
                foreach ($companies as $company) {
                    $label = json_decode($company->white_label, true);
                    if (!is_array($label)) {
                        continue;
                    }

                    $original = $label;
                    if (($label['site_logo'] ?? null) === 'initial-logo.png') {
                        $label['site_logo'] = 'seglo-pos.svg';
                        if (($label['site_title'] ?? null) === hex2bin('446f6f7220536f6674')) {
                            $label['site_title'] = 'Seglo POS';
                        }
                    }

                    foreach (['site_name', 'site_footer', 'site_title'] as $key) {
                        if (is_string($label[$key] ?? null)) {
                            $label[$key] = preg_replace('/\bRetail POS(?: and Stock Software)?\b/i', 'Seglo POS', $label[$key]);
                        }
                    }

                    if ($label !== $original) {
                        DB::table('companies')->where('id', $company->id)
                            ->update(['white_label' => json_encode($label, JSON_THROW_ON_ERROR)]);
                    }
                }
            });
        }

        if (Schema::hasTable('pwa_settings')) {
            DB::table('pwa_settings')->whereIn('app_name', ['Retail POS', 'Retail POS and Stock Software'])
                ->update(['app_name' => 'Seglo POS']);
            DB::table('pwa_settings')->where('short_name', 'RPOS')->update(['short_name' => 'SPOS']);
            Schema::table('pwa_settings', function (Blueprint $table) {
                $table->string('app_name')->default('Seglo POS')->change();
                $table->string('short_name')->default('SPOS')->change();
            });
        }
    }
};
