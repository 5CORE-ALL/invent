<?php

namespace App\Support;

/**
 * Starts an artisan command detached from the web request (output appended to storage/logs/<logName>).
 */
class BackgroundArtisan
{
    /**
     * @param  string  $artisanCmd  e.g. "temu:dil-prmt-apply 'temu' --lightning" (arguments already escaped)
     */
    public static function start(string $artisanCmd, string $logName): void
    {
        $php = PHP_BINARY ?: 'php';
        if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
            $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
            if ($cli !== '') {
                $php = $cli;
            }
        }
        $artisan = base_path('artisan');
        $log = storage_path('logs/'.$logName);
        if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
            pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' '.$artisanCmd, 'r'));

            return;
        }
        pclose(popen('nohup '.escapeshellarg($php).' '.escapeshellarg($artisan).' '.$artisanCmd
            .' >> '.escapeshellarg($log).' 2>&1 &', 'r'));
    }
}
