<?php

namespace App\Services\Lqs;

/**
 * Rule-based Amazon Listing Quality Score (0-100), scored from the live Listings Items API
 * (AmazonSpApiService::getListingForQuality) the same way the other marketplaces are scored.
 *
 * Weights (total 100):
 *   Title 20 · Bullets 15 · Description 10 · Images 22 · Search terms 5 · Attributes 8 · Listing health 10 · Amazon issues 10
 */
class AmazonListingQualityScorer extends StoredListingScorer
{
    /**
     * @param  array<string, mixed>  $content  getListingForQuality()['listing'] plus 'price'
     */
    public function score(array $content): array
    {
        $title = trim((string) ($content['title'] ?? ''));
        $description = $this->plainText((string) ($content['description'] ?? ''));
        if ($description !== '' && strcasecmp($description, $title) === 0) {
            $description = '';
        }

        $bullets = array_values(array_filter(array_map(
            fn ($b) => trim(strip_tags((string) $b)),
            (array) ($content['bullets'] ?? [])
        ), fn ($b) => mb_strlen($b) >= 5));
        $images = $this->cleanUrls((array) ($content['images'] ?? []));
        $price = (float) ($content['price'] ?? 0);

        $checks = [];

        // Title (20): Amazon asks for roughly 80-200 characters; 80+ gets full length marks.
        $checks[] = $this->titleCheck($title, 20, 80);

        // Bullets (15): up to 5 bullets (9 pts) and how substantial they are (6 pts).
        $notes = [];
        $pts = min(5, count($bullets)) * 1.8;
        if (count($bullets) < 5) {
            $notes[] = (count($bullets) === 0 ? 'No bullet points.' : 'Only '.count($bullets).' bullet point(s).').' Add 5 benefit-led bullets.';
        }
        if ($bullets !== []) {
            $avg = array_sum(array_map('mb_strlen', $bullets)) / count($bullets);
            if ($avg >= 100) {
                $pts += 6;
            } elseif ($avg >= 50) {
                $pts += 4;
                $notes[] = 'Bullets average '.round($avg).' characters. Aim for 100+ with concrete specs and benefits.';
            } elseif ($avg >= 25) {
                $pts += 2;
                $notes[] = 'Bullets are short (avg '.round($avg).' chars). Write full benefit sentences of 100+ characters.';
            } else {
                $notes[] = 'Bullets are very short (avg '.round($avg).' chars). Write full benefit sentences.';
            }
        }
        $checks[] = $this->check('Bullets', $pts, 15, $notes);

        // Description (10)
        $checks[] = $this->textCheck(
            'Description', mb_strlen($description), 10, 300,
            'No product description.',
            'Description is only %d characters. Add specs, materials, size and what is in the box (300+).'
        );

        // Images (22): 7+ images is full marks (main on white, angles, in-use, scale, infographic).
        $checks[] = $this->imageCheck(count($images), 22, 7);

        // Search terms (5)
        $checks[] = $this->textCheck(
            'Search terms', mb_strlen(trim((string) ($content['search_terms'] ?? ''))), 5, 100,
            'No backend search terms (generic keywords).',
            'Search terms are only %d characters. Add synonyms and misspellings shoppers use (about 100-250).'
        );

        // Attributes (8)
        $notes = [];
        $pts = 0;
        if (trim((string) ($content['brand'] ?? '')) !== '') {
            $pts += 2;
        } else {
            $notes[] = 'No brand attribute.';
        }
        if (! empty($content['has_dimensions'])) {
            $pts += 2;
        } else {
            $notes[] = 'Package dimensions (L x W x H) are missing.';
        }
        if (! empty($content['has_weight'])) {
            $pts += 2;
        } else {
            $notes[] = 'Package/item weight is missing.';
        }
        $attrCount = (int) ($content['attribute_count'] ?? 0);
        if ($attrCount >= 15) {
            $pts += 2;
        } elseif ($attrCount >= 8) {
            $pts += 1;
            $notes[] = "Only {$attrCount} attributes filled. Fill the category attributes (material, color, size, compatibility) - 15+ is best.";
        } else {
            $notes[] = "Only {$attrCount} attributes filled. Fill the category attributes (material, color, size, compatibility).";
        }
        $checks[] = $this->check('Attributes', $pts, 8, $notes);

        // Listing health (10)
        $notes = [];
        $pts = 0;
        if (! empty($content['buyable'])) {
            $pts += 5;
        } else {
            $state = implode(', ', (array) ($content['statuses'] ?? [])) ?: 'no status';
            $notes[] = "Listing is not buyable on Amazon ({$state}). It cannot sell until fixed.";
        }
        $stock = $content['stock'] ?? null;
        if ($stock === null || (int) $stock > 0) {
            $pts += 3;
        } else {
            $notes[] = 'Amazon stock is 0. The listing shows unavailable.';
        }
        if ($price > 0) {
            $pts += 2;
        } else {
            $notes[] = 'No valid Amazon price.';
        }
        $checks[] = $this->check('Listing health', $pts, 10, $notes);

        // Amazon's own listing issues (10): each ERROR costs 5, each WARNING costs 2.
        $errors = [];
        $warnings = [];
        foreach ((array) ($content['issues'] ?? []) as $issue) {
            $msg = trim((string) ($issue['message'] ?? ''));
            if (($issue['severity'] ?? '') === 'ERROR') {
                $errors[] = $msg;
            } elseif (($issue['severity'] ?? '') === 'WARNING') {
                $warnings[] = $msg;
            }
        }
        $notes = [];
        foreach (array_slice($errors, 0, 3) as $msg) {
            $notes[] = 'Amazon error: '.mb_substr($msg, 0, 160);
        }
        foreach (array_slice($warnings, 0, 3) as $msg) {
            $notes[] = 'Amazon warning: '.mb_substr($msg, 0, 160);
        }
        $checks[] = $this->check('Amazon issues', max(0, 10 - 5 * count($errors) - 2 * count($warnings)), 10, $notes);

        $result = $this->finish($checks);
        $result['facts'] = [
            'title' => $title,
            'bullets' => count($bullets),
            'images' => count($images),
            'price' => $price,
            'errors' => count($errors),
            'warnings' => count($warnings),
        ];

        return $result;
    }
}
