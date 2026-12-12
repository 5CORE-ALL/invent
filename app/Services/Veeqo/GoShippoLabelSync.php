<?php

namespace App\Services\Veeqo;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Label purchases from the GoShippo transactions API. CSV surcharges are copied separately.
 */
class GoShippoLabelSync
{
    public function isConfigured(): bool
    {
        return $this->token() !== '';
    }

    public function sync(int $days = 365): int
    {
        if (! $this->isConfigured() || ! app(LabelSourceSpendSync::class)->ready()) {
            return 0;
        }

        $saved = 0;
        $url = $this->base().'/transactions/';
        $query = [
            'results' => 100,
            'object_created_gte' => now()->subDays(max(1, $days))->utc()->toIso8601String(),
        ];
        $pages = 0;

        while ($url !== '' && $pages < 100) {
            $pages++;
            $response = Http::withHeaders(['Authorization' => 'ShippoToken '.$this->token()])
                ->timeout(60)
                ->acceptJson()
                ->get($url, $query);
            $query = [];
            if (! $response->successful()) {
                Log::warning('GoShippo label sync failed', ['status' => $response->status(), 'page' => $pages]);

                break;
            }
            $json = $response->json();
            $results = array_values(array_filter((array) ($json['results'] ?? []), 'is_array'));
            $rates = $this->ratesFor($results);
            $batch = [];
            foreach ($results as $txn) {
                $mapped = $this->row($txn, $rates);
                if ($mapped !== null) {
                    $batch[] = $mapped;
                }
            }
            $saved += app(LabelSourceSpendSync::class)->upsert($batch);
            $next = trim((string) ($json['next'] ?? ''));
            $url = str_starts_with($next, 'http') ? $next : '';
        }

        return $saved;
    }

    /**
     * @param  list<array<string, mixed>>  $transactions
     * @return array<string, array<string, mixed>>
     */
    private function ratesFor(array $transactions): array
    {
        $ids = [];
        foreach ($transactions as $txn) {
            $rate = $txn['rate'] ?? null;
            if (is_string($rate) && $rate !== '') {
                $ids[$rate] = true;
            }
        }
        $out = [];
        foreach (array_chunk(array_keys($ids), 20) as $chunk) {
            $responses = Http::pool(function ($pool) use ($chunk) {
                foreach ($chunk as $id) {
                    $pool->as($id)
                        ->withHeaders(['Authorization' => 'ShippoToken '.$this->token()])
                        ->timeout(30)
                        ->acceptJson()
                        ->get($this->base().'/rates/'.$id);
                }
            });
            foreach ($responses as $id => $response) {
                if ($response instanceof Response && $response->successful() && is_array($response->json())) {
                    $out[$id] = $response->json();
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $txn
     * @param  array<string, array<string, mixed>>  $rates
     * @return array<string, mixed>|null
     */
    private function row(array $txn, array $rates): ?array
    {
        $id = trim((string) ($txn['object_id'] ?? ''));
        $status = strtoupper((string) ($txn['object_status'] ?? $txn['status'] ?? ''));
        if ($id === '' || ($status !== '' && $status !== 'SUCCESS')) {
            return null;
        }
        $rate = $txn['rate'] ?? null;
        if (is_string($rate)) {
            $rate = $rates[$rate] ?? null;
        }
        if (! is_array($rate) || ! is_numeric($rate['amount'] ?? null)) {
            return null;
        }
        $spent = round((float) $rate['amount'], 2);
        $service = $rate['servicelevel']['name'] ?? $rate['servicelevel_name'] ?? null;
        $carrier = $rate['provider'] ?? null;

        return LabelSourceSpendSync::blank('GoShippo', 'goshippo:'.$id, [
            'order_number' => $this->clip($txn['metadata'] ?? $txn['order'] ?? null, 100),
            'channel_name' => 'GoShippo',
            'shipment_created_at' => $this->date($txn['object_created'] ?? null),
            'carrier_name' => $this->clip($carrier, 255),
            'sub_carrier_id' => $this->clip($carrier, 100),
            'service_name' => $this->clip($service, 255),
            'tracking_number' => $this->clip($txn['tracking_number'] ?? null, 100),
            'label_cost' => $spent,
            'total_cost' => $spent,
            'label_currency' => $this->clip($rate['currency'] ?? 'USD', 10) ?: 'USD',
            'provider_type' => 'GoShippo',
        ]);
    }

    private function token(): string
    {
        return trim((string) config('services.goshippo.api_token', ''));
    }

    private function base(): string
    {
        return rtrim((string) config('services.goshippo.api_base', 'https://api.goshippo.com'), '/');
    }

    private function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function date(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
