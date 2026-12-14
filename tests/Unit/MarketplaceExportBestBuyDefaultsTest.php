<?php

namespace Tests\Unit;

use App\Services\MarketplaceExport\MarketplaceExportService;
use Tests\TestCase;

class MarketplaceExportBestBuyDefaultsTest extends TestCase
{
    private function map(array $columns): array
    {
        $fields = [];
        foreach ($columns as $code => $label) {
            $fields[] = ['code' => $code, 'label' => $label];
        }

        return (new MarketplaceExportService)->defaultMapping($fields);
    }

    public function test_product_title_is_not_put_in_bullet_document_or_video_titles(): void
    {
        $m = $this->map([
            'productName' => 'Product Name',
            'featureBullets.1.title' => 'Feature Bullets: 1: Title',
            'productDocuments.1.title' => 'Product Documents: 1: Title',
            'productVideos.3.title' => 'Product Videos: 3: Title',
        ]);

        $this->assertSame('title', $m['productName']['source']);
        $this->assertArrayNotHasKey('featureBullets.1.title', $m);
        $this->assertArrayNotHasKey('productDocuments.1.title', $m);
        $this->assertArrayNotHasKey('productVideos.3.title', $m);
    }

    public function test_images_and_feature_bullet_descriptions_are_mapped_by_code(): void
    {
        $m = $this->map([
            'frontZoom' => 'Front_Zoom',
            'angleZoom' => 'Angle_Zoom',
            'altViewZoom2' => 'Alt_View_Zoom_2',
            'featureBullets.2.description' => 'Feature Bullets: 2: Description',
        ]);

        $this->assertSame('image_1', $m['frontZoom']['source']);
        $this->assertSame('image_2', $m['angleZoom']['source']);
        $this->assertSame('image_6', $m['altViewZoom2']['source']);
        $this->assertSame('bullet_2', $m['featureBullets.2.description']['source']);
    }

    public function test_longest_text_is_read_from_the_column_instructions(): void
    {
        $this->assertSame(120, MarketplaceExportService::maxLengthOf('Do not include the brand. Minimum Length:1, Maximum Length:120'));
        $this->assertSame(60, MarketplaceExportService::maxLengthOf('The title cannot exceed 60 characters.'));
        $this->assertSame(0, MarketplaceExportService::maxLengthOf('A paragraph that describes the product.'));
    }
}
