<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** eBay Analytics API: the seller standards profiles (current and projected) with every metric, late shipment rate included. */
class EbaySellerStandardsClient
{
    /**
     * @param  string  $token  an access token of the eBay account (eBay 1, 2 or 3)
     * @return array{success: bool, message?: string, profiles?: list<array<string, mixed>>}
     */
    public static function profiles(string $token): array
    {
        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->get('https://api.ebay.com/sell/analytics/v1/seller_standards_profile');
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if ($response->failed()) {
            return ['success' => false, 'message' => 'eBay said HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300)];
        }

        $profiles = [];
        foreach ((array) $response->json('standardsProfiles', []) as $profile) {
            $metrics = [];
            foreach ((array) ($profile['metrics'] ?? []) as $metric) {
                $metrics[] = [
                    'key' => (string) ($metric['metricKey'] ?? ''),
                    'level' => $metric['level'] ?? null,
                    'value' => $metric['value']['value'] ?? null,
                    'numerator' => $metric['value']['numerator'] ?? null,
                    'denominator' => $metric['value']['denominator'] ?? null,
                    'lookback_start' => $metric['lookbackStartDate'] ?? null,
                    'lookback_end' => $metric['lookbackEndDate'] ?? null,
                    'threshold_lower' => $metric['thresholdLowerBound']['value'] ?? null,
                    'threshold_upper' => $metric['thresholdUpperBound']['value'] ?? null,
                ];
            }
            $profiles[] = [
                'program' => $profile['program'] ?? null,
                'cycle' => $profile['cycle']['cycleType'] ?? null,
                'evaluation_date' => $profile['cycle']['evaluationDate'] ?? null,
                'evaluation_month' => $profile['evaluationReason'] ?? null,
                'standards_level' => $profile['standardsLevel'] ?? null,
                'default' => (bool) ($profile['defaultProgram'] ?? false),
                'metrics' => $metrics,
            ];
        }

        return ['success' => true, 'profiles' => $profiles];
    }
}