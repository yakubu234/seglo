<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Handles local update package state and installation.
 * download, and install. Uses bootstrap/blueimp/REST_API_UV.json for current version.
 */
class UpdateService
{


    public const VENDOR_PENDING_FLAG = 'framework/update_vendor_pending';

    private function blueimpPath(string $file = ''): string
    {
        return base_path('bootstrap/blueimp/' . ltrim($file, '/'));
    }

    public function vendorPendingPath(): string
    {
        return storage_path(self::VENDOR_PENDING_FLAG);
    }

    /**
     * @return array{at?: string, message?: string, disabled_modules?: array<int, string>}|null
     */
    public function getVendorPending(): ?array
    {
        $path = $this->vendorPendingPath();
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    public function isVendorPending(): bool
    {
        return is_file($this->vendorPendingPath());
    }

    /**
     * Mark update as waiting for vendor.zip replace.
     * Keeps modules enabled (AppServiceProvider autoload fallback loads new module classes).
     *
     * @return array<int, string>
     */
    public function markVendorPending(string $message = ''): array
    {
        // Repair modules that an older updater may have disabled
        $this->ensurePresentModulesEnabled(['Ecommerce', 'PrintManager']);

        $payload = [
            'at' => date('c'),
            'message' => $message !== '' ? $message : __('Installed successfully.'),
            'disabled_modules' => [],
        ];

        @file_put_contents($this->vendorPendingPath(), json_encode($payload), LOCK_EX);

        return [];
    }

    /**
     * Clear vendor-pending flag and ensure known modules stay enabled.
     */
    public function clearVendorPendingAndRestoreModules(): void
    {
        $pending = $this->getVendorPending();
        $toRestore = $pending['disabled_modules'] ?? [];

        if (is_array($toRestore) && $toRestore !== []) {
            $this->setModulesEnabled($toRestore, true);
        }

        $this->ensurePresentModulesEnabled(['Ecommerce', 'PrintManager']);

        $path = $this->vendorPendingPath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Enable modules that exist on disk (repairs prior disable-for-vendor logic).
     *
     * @param  array<int, string>  $moduleNames
     */
    public function ensurePresentModulesEnabled(array $moduleNames): void
    {
        $toEnable = [];
        foreach ($moduleNames as $name) {
            if (is_dir(base_path('Modules/'.$name)) && is_file(base_path('Modules/'.$name.'/module.json'))) {
                $toEnable[] = $name;
            }
        }

        if ($toEnable !== []) {
            $this->setModulesEnabled($toEnable, true);
        }
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    public function setModulesEnabled(array $moduleNames, bool $enabled): void
    {
        $statusesPath = base_path('modules_statuses.json');
        if (! is_file($statusesPath) || $moduleNames === []) {
            return;
        }

        $statuses = json_decode((string) file_get_contents($statusesPath), true);
        if (! is_array($statuses)) {
            return;
        }

        foreach ($moduleNames as $name) {
            if (array_key_exists($name, $statuses)) {
                $statuses[$name] = $enabled;
            }
        }

        file_put_contents(
            $statusesPath,
            json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
            LOCK_EX
        );
    }

    /**
     * Get current system version from REST_API_UV.json.
     */
    public function getSystemVersion(): string
    {
        $path = $this->blueimpPath('REST_API_UV.json');
        if (!is_file($path)) {
            return '0';
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            return '0';
        }
        $data = json_decode($content, true);
        return (string) ($data['version'] ?? '0');
    }

    public function getUpdateInfo(): ?array
    {
        return null;
    }

    public function verifyUpdateCheck(
        string $username,
        string $purchaseCode,
        string $installationUrl,
        string $ip,
        string $referer,
        string $path
    ): array {
        return ['success' => false, 'message' => __('Online update verification is disabled.')];
    }

    public function downloadFile(string $url, string $localPath): bool
    {
        return false;
    }

    /**
     * Run update: extract zip already in $zipPath to _temp, then caller calls installUpdate().
     */
    public function extractUpdateZip(string $zipPath): bool
    {
        $tempDir = base_path('_temp');
        if (!is_dir($tempDir) && !mkdir($tempDir, 0755, true)) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return false;
        }
        $zip->extractTo($tempDir);
        $zip->close();
        return true;
    }

    /**
     * Install update from _temp: run installer.json (delete, sql), recurse copy, update version file.
     * If the zip had a single root folder, use that folder as content root so files land in project root.
     *
     * @return array{success: bool, message: string}
     */
    public function installUpdate(string $newVersion): array
    {
        $tempDir = base_path('_temp');
        $src = $this->resolveUpdateContentRoot($tempDir);
        $dst = base_path();
        $installerPath = $src . '/installer.json';

        if (!is_file($installerPath)) {
            return ['success' => false, 'message' => __('Package installer missing.')];
        }

        $installer = json_decode(file_get_contents($installerPath), true);
        if (!is_array($installer)) {
            return ['success' => false, 'message' => __('Invalid installer.json.')];
        }

        if (!empty($installer['delete'])) {
            foreach ($installer['delete'] as $filePath) {
                if ($filePath && is_file(base_path($filePath))) {
                    @unlink(base_path($filePath));
                }
            }
        }

        if (!empty($installer['sql'])) {
            foreach ($installer['sql'] as $query) {
                if ($query) {
                    try {
                        DB::unprepared($query);
                    } catch (\Throwable $e) {
                        // log but continue
                    }
                }
            }
        }

        $this->recurseCopy($src, $dst);

        // Remove _temp and build.zip (delete tempDir, not src, in case src was a subdir)
        File::deleteDirectory($tempDir);
        $buildZip = base_path('build.zip');
        if (is_file($buildZip)) {
            @unlink($buildZip);
        }

        // Update REST_API_UV.json with new version
        $uvPath = $this->blueimpPath('REST_API_UV.json');
        if (is_file($uvPath)) {
            $uv = json_decode(file_get_contents($uvPath), true) ?: [];
            $uv['version'] = $newVersion;
            file_put_contents($uvPath, json_encode($uv), LOCK_EX);
        }

        $message = __('Installed successfully.');
        // Bypass Module provider class-not-found until vendor.zip is replaced
        $this->markVendorPending($message);

        return ['success' => true, 'message' => $message];
    }

    /**
     * Resolve the content root inside _temp. If the zip had a single root directory
     * (e.g. _temp/off_pos_laravel/), use that so files are copied to project root, not into a nested folder.
     */
    protected function resolveUpdateContentRoot(string $tempDir): string
    {
        if (!is_dir($tempDir)) {
            return $tempDir;
        }
        $entries = [];
        $dir = opendir($tempDir);
        while (false !== ($entry = readdir($dir))) {
            if ($entry !== '.' && $entry !== '..') {
                $entries[] = $entry;
            }
        }
        closedir($dir);

        if (count($entries) === 1 && is_dir($tempDir . '/' . $entries[0])) {
            return $tempDir . '/' . $entries[0];
        }

        return $tempDir;
    }

    protected function recurseCopy(string $src, string $dst): void
    {
        $dir = opendir($src);
        @mkdir($dst, 0755, true);
        while (false !== ($file = readdir($dir))) {
            if ($file === '.' || $file === '..' || $file === 'installer.json') {
                continue;
            }
            $srcPath = $src . '/' . $file;
            $dstPath = $dst . '/' . $file;
            if (is_dir($srcPath)) {
                $this->recurseCopy($srcPath, $dstPath);
            } else {
                @copy($srcPath, $dstPath);
            }
        }
        closedir($dir);
    }

    /**
     * LP=BD: Verify upgrade license with server (username, purchase_code, upgrade_code).
     * Does not download or execute any remote code.
     *
     * @return array{success: bool, message: string}
     */
    public function verifyUpgradeLicense(
        string $username,
        string $purchaseCode,
        string $upgradeCode,
        string $installationUrl,
        string $ip,
        string $referer,
        string $path
    ): array {
        return ['success' => false, 'message' => __('Online license upgrades are disabled.')];
    }
}
