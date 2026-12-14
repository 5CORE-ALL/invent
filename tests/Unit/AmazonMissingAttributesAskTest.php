<?php

namespace Tests\Unit;

use App\Services\AmazonSpApiService;
use App\Services\MarketplaceManager\AmazonRequiredAttributes;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AmazonMissingAttributesAskTest extends TestCase
{
    private function service(): AmazonRequiredAttributes
    {
        $api = \Mockery::mock(AmazonSpApiService::class);
        $api->shouldReceive('productTypeSchema')->andReturn([
            'success' => true,
            'schema' => [
                'required' => ['model_number', 'speaker_type'],
                'properties' => [
                    'model_number' => [
                        'title' => 'Model Number',
                        'items' => ['properties' => ['value' => ['type' => 'string'], 'marketplace_id' => [], 'language_tag' => []]],
                    ],
                    'speaker_type' => [
                        'title' => 'Speaker Type',
                        'items' => ['properties' => ['value' => ['type' => 'string', 'enum' => ['Woofer', 'Tweeter']], 'marketplace_id' => []]],
                    ],
                ],
            ],
        ]);

        return new AmazonRequiredAttributes($api);
    }

    public function test_missing_fields_named_by_amazon_become_questions(): void
    {
        Cache::flush();
        $asks = $this->service()->asksFromError(
            'FR 15185-17 AL',
            'SPEAKER',
            "FR 15185-17 AL: 'Model Number' is required but missing. 'Speaker Type' is required but missing."
        );

        $this->assertCount(2, $asks);
        $byName = [];
        foreach ($asks as $ask) {
            $byName[$ask['name']] = $ask;
        }
        $this->assertSame('text', $byName['Model Number']['control']);
        $this->assertSame('select', $byName['Speaker Type']['control']);
        $this->assertSame(['Woofer', 'Tweeter'], $byName['Speaker Type']['options']);
        $this->assertTrue($byName['Model Number']['sensitive']);
    }

    public function test_other_errors_are_not_turned_into_questions(): void
    {
        Cache::flush();
        $this->assertSame([], $this->service()->asksFromError('X', 'SPEAKER', 'Amazon rejected the image.'));
    }

    public function test_answers_for_an_unasked_sku_are_refused(): void
    {
        Cache::flush();
        $this->assertSame(-1, $this->service()->saveAnswers('NEVER ASKED', ['Model Number' => '1']));
    }
}
