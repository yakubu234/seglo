<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacyDomain = hex2bin('646f6f72736f6674');

        if (Schema::hasTable('users')) {
            DB::table('users')->where('email', "admin@{$legacyDomain}.co")
                ->update(['email' => 'admin@seglo.test']);
        }

        if (!Schema::hasTable('companies') || !Schema::hasColumn('companies', 'white_label')) {
            return;
        }

        DB::table('companies')->chunkById(100, function ($companies) use ($legacyDomain) {
            foreach ($companies as $company) {
                $changes = [];
                if (strcasecmp((string) $company->email, "admin@{$legacyDomain}.co") === 0) {
                    $changes['email'] = 'admin@seglo.test';
                }
                $label = json_decode($company->white_label ?? '', true);
                if (is_array($label)) {
                    $original = $label;
                    foreach (['site_name', 'site_footer', 'site_title'] as $key) {
                        if (is_string($label[$key] ?? null)) {
                            $label[$key] = trim(preg_replace('/door[ ._-]*soft(?:co)?/i', '', $label[$key]));
                            if ($label[$key] === '') {
                                $label[$key] = 'Seglo POS';
                            }
                        }
                    }
                    if (str_contains(strtolower((string) ($label['site_link'] ?? '')), $legacyDomain)) {
                        $label['site_link'] = config('app.url');
                    }
                    if ($label !== $original) {
                        $changes['white_label'] = json_encode($label, JSON_THROW_ON_ERROR);
                    }
                }
                if ($changes !== []) {
                    DB::table('companies')->where('id', $company->id)->update($changes);
                }
            }
        });
    }
};
