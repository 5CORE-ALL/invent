<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Re-frames a product image to a fixed ratio (1:1 or 3:4) with the same Gemini image API the Raw Images pages use.
 * Used by the "1:1" and "3:4" AI columns of Hero Image Without Watermark.
 */
class HeroRatioImageService
{
    /** ratio => [aspectRatio sent to Gemini, output width, output height] */
    public const RATIOS = [
        '1:1' => ['1:1', 2000, 2000],
        '3:4' => ['3:4', 1500, 2000],
    ];

    public function generate(string $imageBytes, string $instruction, string $ratio): string
    {
        if (! isset(self::RATIOS[$ratio])) {
            throw new \InvalidArgumentException('Unknown ratio: '.$ratio);
        }
        [$aspect, $w, $h] = self::RATIOS[$ratio];

        $key = trim((string) (config('services.raw_images_ai.gemini_key') ?: config('services.gemini.key') ?: ''));
        if ($key === '') {
            throw new \RuntimeException('Set GEMINI_API_KEY in .env to generate these images.');
        }

        $jpeg = $this->toJpeg($imageBytes, 1600);
        if ($jpeg === '') {
            throw new \RuntimeException('The source image could not be read.');
        }

        $prompt = trim($instruction)
            ."\nOutput a ".$ratio.' image ('.$w.'x'.$h.' px). Keep the product itself identical (shape, colors, ports, labels printed on the product).'
            ."\nPhotoreal result, no watermark, no added text or logos.";

        $models = array_values(array_unique(array_filter([
            trim((string) config('services.raw_images_ai.gemini_model', 'gemini-3.1-flash-image-preview')),
            trim((string) config('services.raw_images_ai.gemini_fallback_model', 'gemini-2.5-flash-image')),
        ])));

        $lastError = 'Gemini returned no image.';
        foreach ($models as $model) {
            try {
                $bytes = $this->callGemini($key, $model, $jpeg, $prompt, $aspect);
                if ($bytes !== null) {
                    return $this->fitTo($bytes, $w, $h);
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning('Hero ratio image: Gemini model failed', ['model' => $model, 'error' => $lastError]);
            }
        }

        throw new \RuntimeException($this->friendly($lastError));
    }

    private function callGemini(string $key, string $model, string $jpeg, string $prompt, string $aspect): ?string
    {
        $imageConfig = ['aspectRatio' => $aspect];
        if (str_contains($model, '3.1') || str_contains($model, '3-pro')) {
            $imageConfig['imageSize'] = '2K';
        }

        $delays = [3, 8, 15];
        $attempt = 0;
        while (true) {
            $response = Http::timeout(180)
                ->withHeaders(['x-goog-api-key' => $key, 'Content-Type' => 'application/json'])
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent', [
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [
                            ['text' => $prompt],
                            ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => base64_encode($jpeg)]],
                        ],
                    ]],
                    'generationConfig' => [
                        'responseModalities' => ['TEXT', 'IMAGE'],
                        'imageConfig' => $imageConfig,
                    ],
                ]);

            if ($response->successful()) {
                return $this->imageFromResponse($response->json());
            }

            $msg = trim((string) data_get($response->json(), 'error.message', ''));
            if ($msg === '') {
                $msg = 'Gemini request failed (HTTP '.$response->status().').';
            }
            $overloaded = in_array($response->status(), [500, 502, 503, 504], true)
                || (bool) preg_match('/high demand|overloaded|unavailable|try again later/i', $msg);
            if ($overloaded && isset($delays[$attempt])) {
                sleep($delays[$attempt]);
                $attempt++;

                continue;
            }

            throw new \RuntimeException($msg);
        }
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function imageFromResponse(?array $json): ?string
    {
        foreach ((array) data_get($json, 'candidates.0.content.parts', []) as $part) {
            $b64 = (string) ($part['inlineData']['data'] ?? $part['inline_data']['data'] ?? '');
            if ($b64 === '') {
                continue;
            }
            $bytes = base64_decode($b64, true);
            if (is_string($bytes) && strlen($bytes) > 32) {
                return $bytes;
            }
        }

        return null;
    }

    private function friendly(string $message): string
    {
        if (preg_match('/free_tier|limit:\s*0/i', $message)) {
            return 'Gemini blocked image generation on this API key (free-tier image quota is 0). Enable billing for the key in GEMINI_API_KEY.';
        }
        if (preg_match('/quota|resource.?exhausted|rate.?limit/i', $message)) {
            return 'Gemini rate limit hit. Wait a little and try again.';
        }
        $m = trim((string) preg_replace('/\s+/', ' ', $message));

        return strlen($m) > 240 ? substr($m, 0, 237).'...' : ($m !== '' ? $m : 'Gemini image request failed.');
    }

    private function toJpeg(string $bytes, int $maxEdge): string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return '';
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxEdge / max($w, $h, 1));
        if ($scale < 1) {
            $nw = (int) max(1, round($w * $scale));
            $nh = (int) max(1, round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }
        ob_start();
        imagejpeg($src, null, 88);
        $out = (string) ob_get_clean();
        imagedestroy($src);

        return $out;
    }

    /** Scale to fit inside $w x $h on white (no distortion); exact ratio already requested from Gemini. */
    private function fitTo(string $bytes, int $w, int $h): string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return $bytes;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagefilledrectangle($dst, 0, 0, $w, $h, imagecolorallocate($dst, 255, 255, 255));
        $scale = min($w / max($sw, 1), $h / max($sh, 1));
        $nw = (int) max(1, round($sw * $scale));
        $nh = (int) max(1, round($sh * $scale));
        imagecopyresampled($dst, $src, (int) (($w - $nw) / 2), (int) (($h - $nh) / 2), 0, 0, $nw, $nh, $sw, $sh);
        ob_start();
        imagejpeg($dst, null, 92);
        $out = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return $out !== '' ? $out : $bytes;
    }
}