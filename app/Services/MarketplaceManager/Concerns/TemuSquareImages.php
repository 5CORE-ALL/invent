<?php

namespace App\Services\MarketplaceManager\Concerns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Temu refuses a listing photo that is not exactly 1:1 ("the aspect ratio is not 1:1"). Before a photo goes to Temu this
 * makes a square copy of it: the whole picture is kept (never cropped), centred on a white square as long as its
 * longer side, and saved as a JPEG on our site. The original photo is not touched; only the copy is sent to Temu.
 *
 * Used by Temu2ListingPublishService (also Temu 1) and Temu3ListingPublishService.
 */
trait TemuSquareImages
{
    /** @var array<string, string> source url => url to upload */
    private array $squareImageMemo = [];

    /**
     * The link to upload for this photo: the photo itself when it is already square (or cannot be read here),
     * else the link of a square copy.
     */
    protected function squareImageUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return $url;
        }
        if (isset($this->squareImageMemo[$url])) {
            return $this->squareImageMemo[$url];
        }

        return $this->squareImageMemo[$url] = $this->makeSquareCopy($url);
    }

    private function makeSquareCopy(string $url): string
    {
        try {
            if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
                Log::warning('Temu publish: PHP GD is missing, photo sent as it is', ['url' => $url]);

                return $url;
            }
            $raw = $this->squareReadBytes($url);
            if ($raw === null) {
                Log::warning('Temu publish: could not download the photo to copy it, sent as it is', ['url' => $url]);

                return $url;
            }
            $info = @getimagesizefromstring($raw);
            if (! is_array($info) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
                Log::warning('Temu publish: could not read the photo size, sent as it is', ['url' => $url, 'bytes' => strlen($raw)]);

                return $url;
            }
            $w = (int) $info[0];
            $h = (int) $info[1];
            // Temu cannot fetch cdn.shopify.com links ("The input fileUrl ... is incorrect"), so a Shopify photo is always re-hosted
            // on our site, even when it is already square.
            if ($w === $h && stripos((string) parse_url($url, PHP_URL_HOST), 'shopify') === false) {
                return $url;
            }

            $image = @imagecreatefromstring($raw);
            if ($image === false && function_exists('imagecreatefromwebp') && str_starts_with($raw, 'RIFF')) {
                $tmp = tempnam(sys_get_temp_dir(), 'temusq');
                if (is_string($tmp)) {
                    file_put_contents($tmp, $raw);
                    $image = @imagecreatefromwebp($tmp);
                    @unlink($tmp);
                }
            }
            if ($image === false || $image === null) {
                Log::warning('Temu publish: could not decode the photo, sent as it is', ['url' => $url, 'bytes' => strlen($raw)]);

                return $url;
            }

            $side = max($w, $h, 800 /* Temu wants at least 800 x 800 */);
            $scale = $side / max($w, $h);
            $dw = (int) round($w * $scale);
            $dh = (int) round($h * $scale);
            $canvas = imagecreatetruecolor($side, $side);
            if ($canvas === false) {
                imagedestroy($image);

                return $url;
            }
            imagefilledrectangle($canvas, 0, 0, $side, $side, imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $image, (int) floor(($side - $dw) / 2), (int) floor(($side - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
            ob_start();
            imagejpeg($canvas, null, 92);
            $jpeg = ob_get_clean();
            imagedestroy($image);
            imagedestroy($canvas);
            if (! is_string($jpeg) || ! str_starts_with($jpeg, "\xFF\xD8")) {
                return $url;
            }

            $name = sha1($jpeg).'.jpg';
            $relative = 'listing-manager/images/'.$name;
            if (! Storage::disk('public')->exists($relative)) {
                Storage::disk('public')->put($relative, $jpeg);
            }
            Log::info('Temu publish: made a square copy of a photo', ['source' => $url, 'from' => $w.'x'.$h, 'to' => $side.'x'.$side]);

            return rtrim((string) config('app.url'), '/').'/listing-manager/media/'.$name;
        } catch (\Throwable $e) {
            Log::warning('Temu publish: could not square a photo, sending it as it is', ['url' => $url, 'error' => $e->getMessage()]);

            return $url;
        }
    }

    /**
     * Temu cannot fetch cdn.shopify.com links ("The input fileUrl ... is incorrect"). A Shopify photo is downloaded and
     * saved as a JPEG on our site, and that link is returned. Any other link comes back unchanged.
     *
     * @param  string  $note  what happened, for the error message when Temu still refuses
     */
    protected function rehostShopifyPhoto(string $url, string &$note = ''): string
    {
        $note = '';
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host === '' || ! str_contains($host, 'shopify')) {
            return $url;
        }
        try {
            if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
                $note = 'PHP GD missing';

                return $url;
            }
            $raw = $this->squareReadBytes($url);
            if ($raw === null) {
                // Gone from Shopify? Image Master may still hold the file on our server.
                $raw = $this->localBytesForShopifyUrl($url);
            }
            if ($raw === null) {
                $status = '';
                try {
                    $status = ' (Shopify answered HTTP '.Http::timeout(20)->withoutVerifying()->get($url)->status().')';
                } catch (\Throwable $e) {
                    $status = ' ('.mb_substr($e->getMessage(), 0, 80).')';
                }
                $note = 'could not download the Shopify photo'.$status;
                Log::warning('Temu publish: could not download a Shopify photo to re-host it', ['url' => $url, 'detail' => $status]);

                return $url;
            }
            $image = @imagecreatefromstring($raw);
            if ($image === false && function_exists('imagecreatefromwebp') && str_starts_with($raw, 'RIFF')) {
                $tmp = tempnam(sys_get_temp_dir(), 'temurh');
                if (is_string($tmp)) {
                    file_put_contents($tmp, $raw);
                    $image = @imagecreatefromwebp($tmp);
                    @unlink($tmp);
                }
            }
            if ($image === false || $image === null) {
                $note = 'could not decode the Shopify photo';
                Log::warning('Temu publish: could not decode a Shopify photo', ['url' => $url, 'bytes' => strlen($raw)]);

                return $url;
            }
            $w = imagesx($image);
            $h = imagesy($image);
            $canvas = imagecreatetruecolor($w, $h);
            if ($canvas === false) {
                imagedestroy($image);
                $note = 'could not build the copy';

                return $url;
            }
            imagefilledrectangle($canvas, 0, 0, $w, $h, imagecolorallocate($canvas, 255, 255, 255));
            imagecopy($canvas, $image, 0, 0, 0, 0, $w, $h);
            ob_start();
            imagejpeg($canvas, null, 92);
            $jpeg = ob_get_clean();
            imagedestroy($image);
            imagedestroy($canvas);
            if (! is_string($jpeg) || ! str_starts_with($jpeg, "\xFF\xD8")) {
                $note = 'could not encode the copy';

                return $url;
            }
            $name = sha1($jpeg).'.jpg';
            $relative = 'listing-manager/images/'.$name;
            if (! Storage::disk('public')->exists($relative)) {
                Storage::disk('public')->put($relative, $jpeg);
            }
            $hosted = rtrim((string) config('app.url'), '/').'/listing-manager/media/'.$name;
            $note = 'copied to '.$hosted;
            Log::info('Temu publish: re-hosted a Shopify photo', ['source' => $url, 'copy' => $hosted]);

            return $hosted;
        } catch (\Throwable $e) {
            $note = 'copy failed: '.$e->getMessage();
            Log::warning('Temu publish: re-hosting a Shopify photo failed', ['url' => $url, 'error' => $e->getMessage()]);

            return $url;
        }
    }

    /** Image Master keeps the file of a Shopify photo (product_images.image_path next to cdn_url): read it from our server. */
    private function localBytesForShopifyUrl(string $url): ?string
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('product_images')
                || ! \Illuminate\Support\Facades\Schema::hasColumn('product_images', 'cdn_url')) {
                return null;
            }
            $stripped = preg_replace('/\?.*$/', '', $url) ?: $url;
            $path = \Illuminate\Support\Facades\DB::table('product_images')
                ->whereIn('cdn_url', array_values(array_unique([$url, $stripped])))
                ->whereNotNull('image_path')
                ->where('image_path', '!=', '')
                ->orderByDesc('id')
                ->value('image_path');
            $path = trim((string) $path);
            if ($path === '' || preg_match('#^https?://#i', $path)) {
                return null;
            }
            $relative = ltrim(str_replace('\\', '/', $path), '/');
            $relative = preg_replace('#^storage/#', '', $relative) ?: $relative;
            foreach ([Storage::disk('public')->path($relative), storage_path('app/public/'.$relative), public_path('storage/'.$relative), public_path($relative)] as $file) {
                if (is_file($file) && is_readable($file)) {
                    $raw = @file_get_contents($file);
                    if (is_string($raw) && strlen($raw) > 32) {
                        return $raw;
                    }
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }
    /** The photo's bytes: our own stored copy first, else downloaded. */
    private function squareReadBytes(string $url): ?string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $relative = null;
        if (preg_match('#/listing-manager/media/([^/]+)$#', $path, $m)) {
            $relative = 'listing-manager/images/'.basename(rawurldecode($m[1]));
        } elseif (preg_match('#/storage/(.+)$#', $path, $m)) {
            $relative = ltrim(rawurldecode($m[1]), '/');
        }
        if ($relative !== null) {
            foreach ([Storage::disk('public')->path($relative), storage_path('app/public/'.$relative), public_path('storage/'.$relative)] as $file) {
                if (is_file($file) && is_readable($file)) {
                    $raw = @file_get_contents($file);
                    if (is_string($raw) && strlen($raw) > 32) {
                        return $raw;
                    }
                }
            }
        }
        try {
            $response = Http::timeout(30)->withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; 5CoreListingManager/1.0)',
                'Accept' => 'image/jpeg,image/png,image/webp,image/*',
            ])->get($url);
            if ($response->successful() && strlen($response->body()) > 32) {
                return $response->body();
            }
        } catch (\Throwable) {
        }

        return null;
    }
}
