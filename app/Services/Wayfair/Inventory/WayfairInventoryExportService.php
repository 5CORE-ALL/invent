<?php

namespace App\Services\Wayfair\Inventory;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Downloads Partner Home's "All Inventory" CSV with the existing browser login. Read only.
 */
class WayfairInventoryExportService
{
    public function directory(): string
    {
        return storage_path('app/'.trim((string) config('wayfair_inventory.export.directory', 'wayfair/inventory-exports'), '/'));
    }

    /** Newest stored export, or null. */
    public function latestStored(): ?string
    {
        $files = glob($this->directory().'/inventory-*.csv') ?: [];
        rsort($files);

        return $files[0] ?? null;
    }

    /**
     * @return array{success: bool, path: ?string, message: string}
     */
    public function download(): array
    {
        $cfg = (array) config('wayfair_inventory.export', []);
        $url = trim((string) ($cfg['url'] ?? ''));
        $username = (string) config('wayfair_upload.username', '');
        $password = (string) config('wayfair_upload.password', '');
        if ($url === '') {
            return ['success' => false, 'path' => null, 'message' => 'WAYFAIR_INVENTORY_EXPORT_URL is empty.'];
        }
        if ($username === '' || $password === '') {
            return ['success' => false, 'path' => null, 'message' => 'WAYFAIR_USERNAME and WAYFAIR_PASSWORD are required for the Partner Home inventory export.'];
        }

        $script = (string) ($cfg['browser_script'] ?? base_path('scripts/wayfair/export-inventory.js'));
        if (! is_file($script)) {
            return ['success' => false, 'path' => null, 'message' => 'Export script is missing at scripts/wayfair/export-inventory.js.'];
        }

        $dir = $this->directory();
        $errorDir = storage_path('app/'.trim((string) config('wayfair_upload.error_directory', 'wayfair/errors'), '/'));
        File::ensureDirectoryExists($dir);
        File::ensureDirectoryExists($errorDir);

        $savePath = $dir.'/inventory-'.now()->format('Ymd-His').'.csv';
        $payloadPath = storage_path('app/wayfair/tmp/inventory-export-'.bin2hex(random_bytes(4)).'.json');
        File::ensureDirectoryExists(dirname($payloadPath));
        $timeout = max(60, (int) ($cfg['timeout'] ?? 180));
        file_put_contents($payloadPath, json_encode([
            'portalUrl' => (string) config('wayfair_upload.portal_url'),
            'exportUrl' => $url,
            'username' => $username,
            'password' => $password,
            'savePath' => $savePath,
            'screenshotDir' => $errorDir,
            'timeoutMs' => $timeout * 1000,
            'selectors' => config('wayfair_upload.selectors', []),
        ]));
        chmod($payloadPath, 0600);

        try {
            $process = new Process([(string) config('wayfair_upload.node_binary', 'node'), $script, $payloadPath]);
            $process->setTimeout($timeout + 90);
            $process->run();
            $output = trim($process->getOutput()."\n".$process->getErrorOutput());
        } catch (\Throwable $e) {
            return ['success' => false, 'path' => null, 'message' => $e->getMessage()];
        } finally {
            @unlink($payloadPath);
        }

        $decoded = $this->lastJson($output);
        if ($decoded === null) {
            return ['success' => false, 'path' => null, 'message' => 'Export worker did not return a result. '.mb_substr($output, 0, 400)];
        }
        if (($decoded['state'] ?? '') !== 'success' || ! is_file($savePath)) {
            $message = (string) ($decoded['message'] ?? 'Inventory export failed');
            if (! empty($decoded['screenshot'])) {
                $message .= ' (screenshot: '.$decoded['screenshot'].')';
            }

            return ['success' => false, 'path' => null, 'message' => $message];
        }

        return ['success' => true, 'path' => $savePath, 'message' => (string) ($decoded['message'] ?? 'Downloaded')];
    }

    private function lastJson(string $output): ?array
    {
        $lines = preg_split('/\R/', $output) ?: [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($line === '' || $line[0] !== '{') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
