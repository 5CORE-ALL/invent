<?php

namespace App\Support\Marketplace;

use App\Models\CjdropshippingListingStatus;
use App\Models\ProductMaster;
use App\Services\Ai\AiJsonClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Create Product" import file of the CJ Dropshipping seller portal.
 *
 * The file is made from CJ's own template (resources/cj/cj-create-product-template.xlsx): its three header rows
 * (group names, column names, rules) are kept exactly as CJ gave them and the product rows start on row 4.
 * Every value follows the rule CJ prints under its column (limits, required fields, integer / 2 decimals, URL types).
 *
 * Title, description, photos, price, stock, weight and size come from our masters. What the masters can not know
 * (CJ category, HS code, declared names, material) is typed once per SKU in the export window and remembered.
 */
class CjDropshippingExport
{
    public const CHANNEL = 'cjdropshipping';

    private const PROFILE_KEY = 'cj_export';

    private const FIRST_DATA_ROW = 4;

    /** Values that are typed by hand per SKU and remembered for the next export. */
    public const PROFILE_FIELDS = ['category', 'hs_code', 'declared_cn', 'declared_en', 'material', 'attr_name', 'attr_value', 'self_pickup'];

    /** Everything the export window can change before the file is made. */
    public const EDITABLE = [
        'title', 'category', 'hs_code', 'declared_cn', 'declared_en', 'material', 'attr_name', 'attr_value',
        'price', 'self_pickup', 'declaration_price', 'inventory', 'weight_g', 'length_mm', 'width_mm', 'height_mm',
    ];

    public static function templatePath(): string
    {
        return resource_path('cj/cj-create-product-template.xlsx');
    }

    // ------------------------------------------------------------------ defaults shared by every SKU

    /** @return array<string, string> */
    public static function factoryDefaults(): array
    {
        return [
            'category' => '',
            'hs_code' => '',
            'material' => '',
            'shipping_template' => 'UPS US to PR/US | USPS US to US | GOFO US to PR/US | Fedex US to PR/US',
            'package' => 'Carton',
            'logistics_attribute' => 'Ordinary',
            'warehouse' => '5 Core Inc',
            'auto_list' => 'Enable',
        ];
    }

    private static function defaultsFile(): string
    {
        return storage_path('app/cj_export_defaults.json');
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        $saved = [];
        if (is_file(self::defaultsFile())) {
            $decoded = json_decode((string) @file_get_contents(self::defaultsFile()), true);
            $saved = is_array($decoded) ? $decoded : [];
        }
        $out = self::factoryDefaults();
        foreach ($out as $key => $_) {
            if (array_key_exists($key, $saved) && is_string($saved[$key])) {
                $out[$key] = trim($saved[$key]);
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $defaults */
    public static function saveDefaults(array $defaults): array
    {
        $clean = self::factoryDefaults();
        foreach ($clean as $key => $_) {
            if (array_key_exists($key, $defaults)) {
                $clean[$key] = trim((string) $defaults[$key]);
            }
        }
        @file_put_contents(self::defaultsFile(), json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $clean;
    }

    // ------------------------------------------------------------------ one row per SKU

    /**
     * Rows for the export window (masters + remembered CJ details), with the problems found in each.
     *
     * @param  list<string>  $skus
     * @param  array<string, array<string, mixed>>  $posted  values typed in the window, by SKU (they win over everything)
     * @param  array<string, string>|null  $defaults
     * @return list<array<string, mixed>>
     */
    public static function rows(array $skus, array $posted = [], ?array $defaults = null): array
    {
        $defaults ??= self::defaults();
        $skus = array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $skus), static fn ($s) => $s !== '' && stripos($s, 'PARENT') === false)));
        if ($skus === []) {
            return [];
        }

        $master = [];
        foreach (MasterListingDetails::fetch($skus, false, false)['rows'] as $row) {
            $master[(string) $row['sku']] = $row;
        }
        $products = ProductMaster::query()->whereNull('deleted_at')->whereIn('sku', $skus)->get()
            ->keyBy(static fn ($p) => strtolower(trim((string) $p->sku)));
        $statuses = Schema::hasTable('cjdropshipping_listing_statuses')
            ? CjdropshippingListingStatus::query()->whereIn('sku', $skus)->get()->keyBy(static fn ($r) => strtolower(trim((string) $r->sku)))
            : collect();
        $cjPrices = [];
        if (Schema::hasTable('cj_sprices')) {
            foreach (DB::table('cj_sprices')->whereIn('sku', $skus)->get(['sku', 'sprice']) as $r) {
                $cjPrices[strtolower(trim((string) $r->sku))] = (float) $r->sprice;
            }
        }

        $out = [];
        foreach ($skus as $sku) {
            $key = strtolower($sku);
            $m = $master[$sku] ?? [];
            $product = $products->get($key);
            $status = $statuses->get($key);
            $value = $status && is_array($status->value) ? $status->value : [];
            $profile = is_array($value[self::PROFILE_KEY] ?? null) ? $value[self::PROFILE_KEY] : [];
            $in = $posted[$sku] ?? [];

            $images = self::images((string) ($m['images'] ?? ''));
            $variation = ['type' => '', 'name' => ''];
            try {
                $variation = ListingManagerFamily::attributesForSku($sku);
            } catch (\Throwable) {
            }

            $price = ($cjPrices[$key] ?? 0) > 0 ? $cjPrices[$key] : (float) ($m['price'] ?? 0);
            $weightKg = (float) ($m['weight_kg'] ?? 0);

            $auto = [
                'title' => self::titleFor($product, (string) ($m['title'] ?? '')),
                'category' => (string) ($profile['category'] ?? $defaults['category'] ?? ''),
                'hs_code' => (string) ($profile['hs_code'] ?? $defaults['hs_code'] ?? ''),
                'declared_cn' => (string) ($profile['declared_cn'] ?? ''),
                'declared_en' => (string) ($profile['declared_en'] ?? ''),
                'material' => (string) ($profile['material'] ?? $defaults['material'] ?? ''),
                'attr_name' => (string) ($profile['attr_name'] ?? (trim((string) ($variation['type'] ?? '')) ?: 'Color')),
                'attr_value' => (string) ($profile['attr_value'] ?? trim((string) ($variation['name'] ?? ''))),
                'price' => $price > 0 ? number_format($price, 2, '.', '') : '',
                'self_pickup' => (string) ($profile['self_pickup'] ?? ''),
                'declaration_price' => $price > 0 ? (string) max(1, (int) round($price)) : '',
                'inventory' => (string) min(99999, max(0, (int) ($m['inventory'] ?? 0))),
                'weight_g' => $weightKg > 0 ? (string) max(1, (int) round($weightKg * 1000)) : '',
                'length_mm' => self::mm($m['length_cm'] ?? ''),
                'width_mm' => self::mm($m['width_cm'] ?? ''),
                'height_mm' => self::mm($m['height_cm'] ?? ''),
            ];

            $row = ['sku' => $sku, 'parent' => (string) ($m['parent'] ?? ''), 'images' => $images, 'description_source' => (string) ($m['description'] ?? ''), 'aplus_html' => (string) ($m['aplus_html'] ?? '')];
            foreach (self::EDITABLE as $field) {
                $row[$field] = array_key_exists($field, $in) ? trim((string) $in[$field]) : $auto[$field];
            }
            foreach (['shipping_template', 'package', 'logistics_attribute', 'warehouse', 'auto_list'] as $field) {
                $row[$field] = (string) ($defaults[$field] ?? '');
            }
            // CJ only accepts English letters, numbers, spaces and decimal points in sales attributes / values.
            $row['attr_name'] = self::specText($row['attr_name']);
            $row['attr_value'] = self::specText($row['attr_value']);
            $row['listed_on_cj'] = (string) ($value['listed'] ?? '') === 'Listed';
            $row['problems'] = self::problems($row);
            $out[] = $row;
        }

        return $out;
    }

    /**
     * CJ: a sales attribute / value may only have English letters, numbers, spaces and decimal points, and must start with
     * a letter or number ("4-Way + Grill" is refused). "+" and "&" become "and", other marks become spaces; 30 characters max.
     */
    public static function specText(string $value): string
    {
        $value = str_replace(['+', '&'], ' and ', $value);
        $value = (string) preg_replace('/[^A-Za-z0-9. ]+/', ' ', $value);
        $value = trim((string) preg_replace('/\s+/', ' ', $value));
        $value = ltrim($value, '. ');

        return rtrim(mb_substr($value, 0, 30));
    }
    /** Image links CJ accepts (http/https, jpg / jpeg / png / webp), in master order, de-duplicated. */
    private static function images(string $joined): array
    {
        $urls = [];
        foreach (preg_split('/,\s+(?=https?:)/i', $joined) ?: [] as $url) {
            $url = trim($url);
            if ($url !== '' && preg_match('#^https?://#i', $url) && preg_match('#\.(jpe?g|png|webp)(\?|$)#i', $url)) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    private static function mm(mixed $cm): string
    {
        $n = (float) $cm;

        return $n > 0 ? (string) max(1, (int) round($n * 10)) : '';
    }

    /** The longest Title Master title that fits CJ's 200 characters, else the one the masters loader gives. */
    private static function titleFor(?ProductMaster $product, string $fallback): string
    {
        if ($product) {
            foreach (['title100', 'title80', 'title150', 'title75', 'title60'] as $col) {
                $v = trim((string) ($product->getAttribute($col) ?? ''));
                if ($v !== '' && mb_strlen($v) <= 200) {
                    return $v;
                }
            }
        }

        return trim($fallback);
    }

    /**
     * Description cell, laid out like the A+ content: text, picture, text, picture ... (CJ: content items are separated
     * by "|", picture links must be jpg / jpeg / png / webp, 3000 characters in all, at least one picture).
     * The order comes from the A+ HTML of the SKU; without A+, the Description Master text is cut into parts
     * and a picture is put after each part.
     *
     * @param  array<string, mixed>  $row
     */
    public static function descriptionCell(array $row): string
    {
        $blocks = self::contentBlocks($row);

        return $blocks === [] ? '' : self::fitBlocks($blocks);
    }

    /**
     * The ordered text / picture blocks of a SKU's CJ description (A+ order, or description text cut into parts).
     *
     * @param  array<string, mixed>  $row  needs images, aplus_html, description_source
     * @return list<array<string, string>>
     */
    public static function contentBlocks(array $row): array
    {
        $blocks = self::aplusBlocks((string) ($row['aplus_html'] ?? ''));
        $pictures = count(array_filter($blocks, static fn ($b) => isset($b['i'])));
        $texts = count(array_filter($blocks, static fn ($b) => isset($b['t'])));
        if ($pictures === 0 || $texts === 0) {
            $blocks = self::interleave((string) ($row['description_source'] ?? ''), (array) ($row['images'] ?? []));
        }

        return $blocks;
    }

    /**
     * CJ-style content of one SKU for the Description Master "CJ A+" column, to paste into the description box of an
     * existing CJ product (whole content, nothing cut): rich HTML, plain text and the import-file text.
     *
     * @return array<string, mixed>
     */
    public static function contentFor(string $sku): array
    {
        $m = MasterListingDetails::fetch([$sku], false, false)['rows'][0] ?? null;
        if (! $m) {
            return ['success' => false, 'message' => 'SKU not found.'];
        }
        $aplus = (string) ($m['aplus_html'] ?? '');
        $row = [
            'images' => self::images((string) ($m['images'] ?? '')),
            'aplus_html' => $aplus,
            'description_source' => (string) ($m['description'] ?? ''),
        ];
        $blocks = self::contentBlocks($row);
        if ($blocks === []) {
            return ['success' => false, 'message' => 'Nothing to show: this SKU has no A+ content, description or photos yet.'];
        }

        $usedAplus = self::aplusBlocks($aplus) !== []
            && count(array_filter(self::aplusBlocks($aplus), static fn ($b) => isset($b['i']))) > 0
            && count(array_filter(self::aplusBlocks($aplus), static fn ($b) => isset($b['t']))) > 0;

        $html = '';
        $markerHtml = '';
        $text = [];
        $urls = [];
        foreach ($blocks as $b) {
            if (isset($b['t'])) {
                $p = '<p>'.htmlspecialchars($b['t'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>';
                $html .= $p;
                $markerHtml .= $p;
                $text[] = $b['t'];
            } else {
                $urls[] = $b['i'];
                $n = count($urls);
                $html .= '<p><img src="'.htmlspecialchars($b['i'], ENT_QUOTES, 'UTF-8').'" alt="" style="max-width:100%;"></p>';
                $markerHtml .= '<p><strong>[PICTURE '.$n.']</strong></p>';
                $text[] = '[PICTURE '.$n.']';
            }
        }

        return [
            'success' => true,
            'source' => $usedAplus ? 'A+ content' : 'Description Master text and photos',
            'html' => $html,
            'marker_html' => $markerHtml,
            'picture_urls' => $urls,
            'text' => implode("\n\n", $text),
            'import_text' => self::fitBlocks($blocks),
            'pictures' => count(array_filter($blocks, static fn ($b) => isset($b['i']))),
            'chars' => mb_strlen(implode(' ', array_map(static fn ($b) => $b['t'] ?? '', $blocks))),
        ];
    }

    /**
     * The A+ HTML as ordered blocks: ['t' => one line of text] and ['i' => picture link], in reading order.
     *
     * @return list<array<string, string>>
     */
    private static function aplusBlocks(string $html): array
    {
        $html = trim($html);
        if ($html === '') {
            return [];
        }
        if (preg_match('/<[a-z!\/][^>]*>/i', $html) !== 1) {
            $t = self::oneLine(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $t === '' ? [] : [['t' => $t]];
        }
        $html = (string) preg_replace('#<(script|style|noscript|svg|video|iframe)\b[^>]*>.*?</\1>#is', '', $html);

        $dom = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $blocks = [];
        $buffer = '';
        $flush = static function () use (&$blocks, &$buffer): void {
            $t = self::oneLine($buffer);
            if ($t !== '' && $t !== '•') {
                $blocks[] = ['t' => $t];
            }
            $buffer = '';
        };
        $breaks = ['p', 'div', 'li', 'ul', 'ol', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr', 'td', 'th', 'table', 'section', 'article', 'br'];
        $walk = static function (\DOMNode $node) use (&$walk, &$buffer, &$blocks, $flush, $breaks): void {
            foreach ($node->childNodes as $child) {
                if ($child->nodeType === XML_TEXT_NODE) {
                    $buffer .= $child->nodeValue;

                    continue;
                }
                if ($child->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }
                $tag = strtolower($child->nodeName);
                if ($tag === 'img') {
                    $src = trim((string) ($child->getAttribute('src') ?: $child->getAttribute('data-src')));
                    if ($src !== '' && preg_match('#^https?://#i', $src) === 1 && preg_match('#\.(jpe?g|png|webp)(\?|$)#i', $src) === 1) {
                        $flush();
                        if ((end($blocks)['i'] ?? '') !== $src) {
                            $blocks[] = ['i' => $src];
                        }
                    }

                    continue;
                }
                if ($tag === 'table' && $child->getElementsByTagName('img')->length === 0) {
                    $flush();
                    $rowsText = [];
                    foreach ($child->getElementsByTagName('tr') as $tr) {
                        $cells = [];
                        foreach ($tr->childNodes as $cell) {
                            if ($cell->nodeType === XML_ELEMENT_NODE && in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                                $cells[] = self::oneLine($cell->textContent);
                            }
                        }
                        if (array_filter($cells, static fn ($x) => $x !== '') !== []) {
                            $rowsText[] = $cells;
                        }
                    }
                    if (count($rowsText) === 2 && count($rowsText[0]) === count($rowsText[1]) && count($rowsText[0]) > 1) {
                        // Heading row + text row: "HEADING: text" for each column, so the table reads as a list.
                        foreach ($rowsText[0] as $ci => $head) {
                            $line = trim(rtrim($head, ':').($head !== '' && $rowsText[1][$ci] !== '' ? ': ' : '').$rowsText[1][$ci]);
                            if ($line !== '') {
                                $blocks[] = ['t' => $line];
                            }
                        }
                    } else {
                        foreach ($rowsText as $cells) {
                            foreach ($cells as $cellText) {
                                if ($cellText !== '') {
                                    $blocks[] = ['t' => $cellText];
                                }
                            }
                        }
                    }

                    continue;
                }
                $isBreak = in_array($tag, $breaks, true);
                if ($isBreak) {
                    $flush();
                }
                if ($tag === 'li') {
                    $buffer .= '• ';
                }
                $walk($child);
                if ($isBreak) {
                    $flush();
                }
            }
        };
        $walk($dom->documentElement ?? $dom);
        $flush();

        return $blocks;
    }

    private static function oneLine(string $text): string
    {
        $text = str_replace(["\u{00a0}", '|', '｜'], [' ', '/', '/'], $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * No A+ to follow: cut the text into parts and put one picture after each part.
     *
     * @param  list<string>  $images
     * @return list<array<string, string>>
     */
    private static function interleave(string $text, array $images): array
    {
        if ($images === []) {
            return [];
        }
        // Photos after the carousel's five are the detail ones; with fewer, the first ones are used again.
        $detail = count($images) > 5 ? array_slice($images, 5, 6) : array_slice($images, 0, 3);

        $pieces = [];
        foreach (preg_split('/\R+/u', $text) ?: [] as $line) {
            $line = self::oneLine($line);
            if ($line === '') {
                continue;
            }
            foreach (preg_split('/(?<=[.!?])\s+(?=[A-Z0-9])/u', $line) ?: [$line] as $sentence) {
                if (trim($sentence) !== '') {
                    $pieces[] = trim($sentence);
                }
            }
        }
        if ($pieces === []) {
            return array_map(static fn ($u) => ['i' => $u], $detail);
        }

        $groups = min(count($detail), count($pieces));
        $target = array_sum(array_map('mb_strlen', $pieces)) / $groups;
        $blocks = [];
        $current = '';
        $used = 0;
        foreach ($pieces as $i => $piece) {
            $current .= ($current === '' ? '' : ' ').$piece;
            $left = count($pieces) - $i - 1;
            $groupsLeft = $groups - $used - 1;
            if ($used < $groups && ($left === $groupsLeft || (mb_strlen($current) >= $target && $left >= $groupsLeft)) && $left >= 0) {
                $blocks[] = ['t' => $current];
                $blocks[] = ['i' => $detail[$used]];
                $used++;
                $current = '';
            }
        }
        if ($current !== '') {
            $blocks[] = ['t' => $current];
        }

        return $blocks;
    }

    /**
     * Joins the blocks with "|" inside CJ's 3000 characters: pictures (up to 8) are kept first, the texts share what is left.
     *
     * @param  list<array<string, string>>  $blocks
     */
    private static function fitBlocks(array $blocks): string
    {
        // Keep at most 8 pictures (the first ones).
        $seen = 0;
        $blocks = array_values(array_filter($blocks, static function ($b) use (&$seen) {
            if (! isset($b['i'])) {
                return true;
            }

            return ++$seen <= 8;
        }));

        $limit = 3000;
        $textLen = static fn (array $bs): int => array_sum(array_map(static fn ($b) => isset($b['t']) ? mb_strlen($b['t']) : 0, $bs));
        $picLen = static fn (array $bs): int => array_sum(array_map(static fn ($b) => isset($b['i']) ? mb_strlen($b['i']) : 0, $bs));
        $overhead = static fn (array $bs): int => max(0, count($bs) - 1) * 3;

        // Too many pictures for a useful amount of text: drop pictures from the end (never the first one).
        while (count(array_filter($blocks, static fn ($b) => isset($b['i']))) > 1
            && $limit - $picLen($blocks) - $overhead($blocks) < min(400, $textLen($blocks))) {
            for ($k = count($blocks) - 1; $k >= 0; $k--) {
                if (isset($blocks[$k]['i'])) {
                    array_splice($blocks, $k, 1);
                    break;
                }
            }
        }

        $room = $limit - $picLen($blocks) - $overhead($blocks);
        $total = $textLen($blocks);
        if ($total > $room) {
            $ratio = max(0.0, $room / max(1, $total));
            foreach ($blocks as $k => $b) {
                if (! isset($b['t'])) {
                    continue;
                }
                $keep = max(30, (int) floor(mb_strlen($b['t']) * $ratio));
                if (mb_strlen($b['t']) > $keep) {
                    $cut = mb_substr($b['t'], 0, $keep);
                    $space = mb_strrpos($cut, ' ');
                    $blocks[$k]['t'] = rtrim($space !== false && $space > $keep * 0.6 ? mb_substr($cut, 0, $space) : $cut);
                }
            }
        }
        // Short texts can still push it over after the 30-character minimum: cut from the last text backwards.
        $join = static function (array $bs): string {
            $out = '';
            $prevPic = null;
            foreach ($bs as $b) {
                $isPic = isset($b['i']);
                $piece = $isPic ? $b['i'] : $b['t'];
                if ($prevPic !== null) {
                    $out .= ($prevPic && $isPic) ? '|' : ' | ';
                }
                $out .= $piece;
                $prevPic = $isPic;
            }

            return $out;
        };
        $out = $join($blocks);
        while (mb_strlen($out) > $limit && count($blocks) > 1) {
            for ($k = count($blocks) - 1; $k >= 0; $k--) {
                if (isset($blocks[$k]['t'])) {
                    array_splice($blocks, $k, 1);
                    break;
                }
            }
            $out = $join($blocks);
        }

        return $out;
    }
    // ------------------------------------------------------------------ the template's own lists

    /**
     * What CJ lets you choose, read from the template: Category List, Logistics Info (packaging, logistics attribute,
     * material, shipping template) and Shipping Warehouse. Cached until the template file changes.
     *
     * @return array{categories: list<string>, packaging: list<string>, logistics_attributes: list<string>, materials: list<string>, shipping_templates: list<string>, warehouses: list<string>}
     */
    public static function options(): array
    {
        $path = self::templatePath();
        $key = 'cj_template_options_'.(is_file($path) ? filemtime($path) : 0);

        return \Illuminate\Support\Facades\Cache::remember($key, 86400, static function () use ($path): array {
            $out = ['categories' => [], 'packaging' => [], 'logistics_attributes' => [], 'materials' => [], 'shipping_templates' => [], 'warehouses' => []];
            try {
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
                $reader->setReadDataOnly(true);
                $reader->setLoadSheetsOnly(['Category List', 'Logistics Info', 'Shipping Warehouse']);
                $book = $reader->load($path);
                $column = static function ($sheet, string $col, int $from): array {
                    $values = [];
                    foreach ($sheet->rangeToArray($col.$from.':'.$col.max($from, $sheet->getHighestRow()), null, true, false) as $r) {
                        $v = trim((string) ($r[0] ?? ''));
                        if ($v !== '') {
                            $values[] = $v;
                        }
                    }

                    return array_values(array_unique($values));
                };
                if ($sheet = $book->getSheetByName('Category List')) {
                    $out['categories'] = $column($sheet, 'A', 3);
                }
                if ($sheet = $book->getSheetByName('Logistics Info')) {
                    $out['packaging'] = $column($sheet, 'A', 2);
                    $out['logistics_attributes'] = $column($sheet, 'B', 2);
                    $out['materials'] = $column($sheet, 'C', 2);
                    $out['shipping_templates'] = $column($sheet, 'D', 2);
                }
                if ($sheet = $book->getSheetByName('Shipping Warehouse')) {
                    $out['warehouses'] = $column($sheet, 'A', 2);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('CJ export: could not read the template lists: '.$e->getMessage());
            }

            return $out;
        });
    }

    // ------------------------------------------------------------------ the template's rules

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    public static function problems(array $row): array
    {
        $p = [];
        $han = static fn (string $s): bool => preg_match('/\p{Han}/u', $s) === 1;
        $len = static fn (string $s): int => mb_strlen($s);
        $money = static fn (string $s): bool => preg_match('/^\d{1,5}(\.\d{1,2})?$/', $s) === 1 && (float) $s >= 0.01 && (float) $s <= 99999;
        $whole = static fn (string $s, int $min, int $max): bool => preg_match('/^\d+$/', $s) === 1 && (int) $s >= $min && (int) $s <= $max;

        $sku = (string) $row['sku'];
        if ($len($sku) > 30) {
            $p[] = 'SKU is longer than 30 characters (CJ limit)';
        }
        if ($han($sku)) {
            $p[] = 'SKU has Chinese characters';
        }
        if (trim((string) $row['category']) === '') {
            $p[] = 'Category is required (copy it from CJ\'s Category List)';
        }
        $title = (string) $row['title'];
        if ($title === '') {
            $p[] = 'Product name is empty (add a Title Master title)';
        } elseif ($len($title) > 200) {
            $p[] = 'Product name is over 200 characters';
        } elseif ($han($title)) {
            $p[] = 'Product name must not have Chinese characters';
        }
        if (count((array) $row['images']) === 0) {
            $p[] = 'No usable photo (needs a jpg / jpeg / png / webp link in Image Master)';
        }
        if (self::descriptionCell($row) === '' || trim((string) $row['description_source']) === '') {
            $p[] = 'Description is empty (add it in Description Master)';
        }
        $hs = (string) $row['hs_code'];
        if ($hs === '') {
            $p[] = 'HS code is required';
        } elseif (preg_match('/^\d{6,10}$/', $hs) !== 1) {
            $p[] = 'HS code must be 6-10 digits';
        }
        $cn = (string) $row['declared_cn'];
        if ($cn === '' || $len($cn) > 50) {
            $p[] = 'Declared name (Chinese) is required, 1-50 characters';
        }
        $en = (string) $row['declared_en'];
        if ($en === '' || $len($en) > 100) {
            $p[] = 'Declared name (English) is required, 1-100 characters';
        }
        foreach (['package' => 'Package', 'logistics_attribute' => 'Logistics attribute'] as $field => $label) {
            if (trim((string) $row[$field]) === '') {
                $p[] = $label.' is required (set it in the defaults)';
            }
        }
        if (trim((string) $row['material']) === '') {
            $p[] = 'Material is required';
        }
        $attrName = (string) $row['attr_name'];
        $attrValue = (string) $row['attr_value'];
        if ($attrName === '' || $len($attrName) > 30 || $han($attrName)) {
            $p[] = 'Sales attribute must be 1-30 characters, no Chinese (e.g. Color)';
        }
        if ($attrValue === '' || $len($attrValue) > 30 || $han($attrValue)) {
            $p[] = 'Attribute value must be 1-30 characters, no Chinese (e.g. Silver)';
        }
        if (! $money((string) $row['price'])) {
            $p[] = 'Commodity price must be 0.01-99999 with up to 2 decimals';
        }
        if ((string) $row['self_pickup'] !== '' && ! $money((string) $row['self_pickup'])) {
            $p[] = 'Self-pickup price must be 0.01-99999 with up to 2 decimals';
        }
        if (! $whole((string) $row['declaration_price'], 1, 99999)) {
            $p[] = 'Declaration price must be a whole number 1-99999';
        }
        if (! in_array((string) $row['auto_list'], ['Enable', 'Disable'], true)) {
            $p[] = 'Auto List must be Enable or Disable';
        }
        if (trim((string) $row['warehouse']) === '') {
            $p[] = 'Shipping warehouse is required, otherwise CJ does not list the SKU';
        }
        if (! $whole((string) $row['inventory'], 0, 99999)) {
            $p[] = 'Inventory must be a whole number 0-99999';
        }
        foreach (['weight_g' => ['Weight (g)', 99999999], 'length_mm' => ['Length (mm)', 999999], 'width_mm' => ['Width (mm)', 999999], 'height_mm' => ['Height (mm)', 999999]] as $field => [$label, $max]) {
            if (! $whole((string) $row[$field], 1, $max)) {
                $p[] = $label.' must be a whole number 1-'.$max.' (fill it in Dim/Wt Master)';
            }
        }

        // Values CJ lets you choose must be in the template's own lists (Category List, Logistics Info, Shipping Warehouse).
        $opt = self::options();
        if ($opt['categories'] !== [] && trim((string) $row['category']) !== '' && ! in_array(trim((string) $row['category']), $opt['categories'], true)) {
            $p[] = 'Category is not in CJ\'s Category List (pick one from the list)';
        }
        $notIn = static function (string $value, array $allowed): array {
            $bad = [];
            $lower = array_map('mb_strtolower', $allowed);
            foreach (array_filter(array_map('trim', preg_split('/[|｜]/u', $value) ?: [])) as $part) {
                if (! in_array(mb_strtolower($part), $lower, true)) {
                    $bad[] = $part;
                }
            }

            return $bad;
        };
        foreach ([
            'package' => ['Package', 'packaging'], 'logistics_attribute' => ['Logistics attribute', 'logistics_attributes'],
            'material' => ['Material', 'materials'], 'shipping_template' => ['Shipping template', 'shipping_templates'],
        ] as $field => [$label, $list]) {
            if ($opt[$list] !== [] && trim((string) $row[$field]) !== '' && ($bad = $notIn((string) $row[$field], $opt[$list])) !== []) {
                $p[] = $label.' not in the template list: '.implode(', ', $bad);
            }
        }
        if ($opt['warehouses'] !== [] && trim((string) $row['warehouse']) !== '' && ! in_array(trim((string) $row['warehouse']), $opt['warehouses'], true)) {
            $p[] = 'Shipping warehouse is not in the template\'s Shipping Warehouse list';
        }

        return $p;
    }

    // ------------------------------------------------------------------ remembered per-SKU details

    /**
     * @param  array<string, array<string, mixed>>  $posted
     */
    public static function remember(array $posted): void
    {
        if (! Schema::hasTable('cjdropshipping_listing_statuses')) {
            return;
        }
        $service = app(SheetListingCatalogService::class);
        foreach ($posted as $sku => $fields) {
            $keep = [];
            foreach (self::PROFILE_FIELDS as $field) {
                if (array_key_exists($field, $fields)) {
                    $keep[$field] = trim((string) $fields[$field]);
                }
            }
            if ($keep === []) {
                continue;
            }
            // A cleared box removes the remembered value (saveProfile drops empty values; null clears the old one).
            foreach ($keep as $field => $v) {
                if ($v === '') {
                    $keep[$field] = null;
                }
            }
            try {
                $service->saveProfile(self::CHANNEL, (string) $sku, self::PROFILE_KEY, $keep);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('CJ export: could not remember details', ['sku' => $sku, 'error' => $e->getMessage()]);
            }
        }
    }

    // ------------------------------------------------------------------ the file

    /**
     * Makes the import file by filling CJ's own template.
     *
     * CJ rejects a file that is re-saved by another spreadsheet library ("does not match the template format"), so the
     * template package is NOT re-written: every sheet (Filling Guide, Create Product, Example, Logistics Info, Shipping
     * Warehouse, Category List) and every other part stays byte for byte as CJ made it. Only the product rows (row 4
     * down) of the "Create Product" sheet and their texts in the shared-strings part are changed.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return string path of the new .xlsx
     */
    public static function build(array $rows, string $spuSuffix = ''): string
    {
        $target = tempnam(sys_get_temp_dir(), 'cjx');
        copy(self::templatePath(), $target);

        $zip = new \ZipArchive;
        if ($zip->open($target) !== true) {
            throw new \RuntimeException('The CJ template could not be opened.');
        }
        $fail = static function (string $message) use ($zip): never {
            $zip->close();
            throw new \RuntimeException($message);
        };

        // Which file is the "Create Product" sheet.
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $rels = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (preg_match('#<sheet [^>]*name="Create Product"[^>]*r:id="([^"]+)"#', $workbook, $sheetRef) !== 1
            || preg_match('#<Relationship [^>]*Id="'.preg_quote($sheetRef[1], '#').'"[^>]*Target="([^"]+)"#', $rels, $sheetTarget) !== 1
            && preg_match('#<Relationship [^>]*Target="([^"]+)"[^>]*Id="'.preg_quote($sheetRef[1], '#').'"#', $rels, $sheetTarget) !== 1) {
            $fail('The "Create Product" sheet was not found in the CJ template.');
        }
        $sheetPath = 'xl/'.ltrim($sheetTarget[1], '/');
        $sheetXml = (string) $zip->getFromName($sheetPath);
        $sstXml = (string) $zip->getFromName('xl/sharedStrings.xml');
        if ($sheetXml === '' || $sstXml === '') {
            $fail('The CJ template is missing its sheet.');
        }

        // The template's shared strings (used by every sheet - all of them stay), to read the header row.
        preg_match_all('#<si>(.*?)</si>#s', $sstXml, $items);
        $texts = [];
        foreach ($items[1] as $inner) {
            preg_match_all('#<t[^>]*>(.*?)</t>#s', $inner, $parts);
            $texts[] = html_entity_decode(implode('', $parts[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        $known = count($texts);

        // Column letter of every header (row 2), so the rows follow the template if CJ moves a column.
        $col = [];
        if (preg_match('#<row r="2"[^>]*>(.*?)</row>#s', $sheetXml, $row2) === 1) {
            preg_match_all('#<c r="([A-Z]+)2"[^>]*t="s"[^>]*><v>(\d+)</v>#', $row2[1], $cells, PREG_SET_ORDER);
            foreach ($cells as $cell) {
                $col[trim($texts[(int) $cell[2]] ?? '')] = $cell[1];
            }
        }
        if (! isset($col['SPU Item Number'], $col['Product Name'])) {
            $fail('The CJ template headers could not be read.');
        }

        // Row 4 of the template carries the cell style of every column; the new cells use the same.
        $style = [];
        if (preg_match('#<row r="'.self::FIRST_DATA_ROW.'"[^>]*>(.*?)</row>#s', $sheetXml, $r4) === 1) {
            preg_match_all('#<c r="([A-Z]+)'.self::FIRST_DATA_ROW.'"[^>]*?s="(\d+)"#', $r4[1], $styles, PREG_SET_ORDER);
            foreach ($styles as $st) {
                $style[$st[1]] = $st[2];
            }
        }

        $added = [];
        $refs = 0;
        $index = static function (string $text) use (&$added, $known): int {
            if (! isset($added[$text])) {
                $added[$text] = $known + count($added);
            }

            return $added[$text];
        };
        $clean = static fn (string $v): string => (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v);

        $newRows = [];
        $r = self::FIRST_DATA_ROW;
        foreach ($rows as $row) {
            $images = (array) $row['images'];
            $values = [
                'Product Hierarchy' => 'Single SKU Product',
                'Category' => $row['category'],
                'SPU Item Number' => $row['sku'].$spuSuffix,
                'Product Name' => $row['title'],
                'Product Image 1' => $images[0] ?? '',
                'Product Image 2' => $images[1] ?? '',
                'Product Image 3' => $images[2] ?? '',
                'Product Image 4' => $images[3] ?? '',
                'Product Image 5' => $images[4] ?? '',
                'Description' => self::descriptionCell($row),
                'HS Code' => $row['hs_code'],
                'Declared Name (Chinese)' => $row['declared_cn'],
                'Declared Name' => $row['declared_en'],
                'Shipping Template' => $row['shipping_template'],
                'Package' => $row['package'],
                'Logistics attribute' => $row['logistics_attribute'],
                'Material' => $row['material'],
                'SKU Item Number' => $row['sku'].$spuSuffix,
                'Sales Attribute/Specification 1' => $row['attr_name'],
                'Attribute Value / Spec Value 1' => $row['attr_value'],
                'SKU/Variant Image' => $images[0] ?? '',
                'Commodity price ($)' => number_format((float) $row['price'], 2, '.', ''),
                'Self-pickup Price ($)' => (string) $row['self_pickup'] !== '' ? number_format((float) $row['self_pickup'], 2, '.', '') : '',
                'Declaration Price ($)' => (string) (int) $row['declaration_price'],
                'Auto List' => $row['auto_list'],
                'Shipping Warehouse 1' => $row['warehouse'],
                'Inventory 1' => (string) (int) $row['inventory'],
                'Weight(Packaging Included) (g)' => (string) (int) $row['weight_g'],
                'Length (mm)' => (string) (int) $row['length_mm'],
                'Width (mm)' => (string) (int) $row['width_mm'],
                'Height (mm)' => (string) (int) $row['height_mm'],
            ];

            // Cells go in column order; every value is a text cell, as CJ itself stores the file.
            $cells = [];
            foreach ($values as $header => $value) {
                $value = $clean(trim((string) $value));
                if ($value === '' || ! isset($col[$header])) {
                    continue;
                }
                $letters = $col[$header];
                $s = isset($style[$letters]) ? ' s="'.$style[$letters].'"' : '';
                $cells[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($letters)] = '<c r="'.$letters.$r.'"'.$s.' t="s"><v>'.$index($value).'</v></c>';
                $refs++;
            }
            ksort($cells);
            $newRows[$r] = '<row r="'.$r.'">'.implode('', $cells).'</row>';
            $r++;
        }

        // Sheet: rows 1-3 untouched, the new rows from row 4, and any later blank styled rows of the template kept.
        preg_match('#<sheetData>(.*)</sheetData>#s', $sheetXml, $sd);
        preg_match_all('#<row r="(\d+)"[^>]*?(?:/>|>.*?</row>)#s', $sd[1] ?? '', $oldRows, PREG_SET_ORDER);
        $body = '';
        $last = 3;
        foreach ($oldRows as $old) {
            $n = (int) $old[1];
            if ($n < self::FIRST_DATA_ROW) {
                $body .= $old[0];
                $last = max($last, $n);
            }
        }
        $maxNew = $r - 1;
        for ($n = self::FIRST_DATA_ROW; $n <= $maxNew; $n++) {
            $body .= $newRows[$n];
        }
        foreach ($oldRows as $old) {
            if ((int) $old[1] > $maxNew) {
                $body .= $old[0];
                $last = max($last, (int) $old[1]);
            }
        }
        $last = max($last, $maxNew);
        $sheetXml = (string) preg_replace_callback('#<sheetData>.*</sheetData>#s', static fn () => '<sheetData>'.$body.'</sheetData>', $sheetXml, 1);
        $sheetXml = (string) preg_replace('#<dimension ref="A1:([A-Z]+)\d+"/>#', '<dimension ref="A1:$1'.$last.'"/>', $sheetXml, 1);

        // Shared strings: all of the template's, then the new ones at the end.
        $sst = '';
        foreach (array_keys($added) as $text) {
            $sst .= '<si><t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></si>';
        }
        preg_match('#<sst[^>]*\bcount="(\d+)"#', $sstXml, $cnt);
        $sstXml = (string) preg_replace('#<sst([^>]*)\bcount="\d+"#', '<sst$1count="'.((int) ($cnt[1] ?? 0) + $refs).'"', $sstXml, 1);
        $sstXml = (string) preg_replace('#uniqueCount="\d+"#', 'uniqueCount="'.($known + count($added)).'"', $sstXml, 1);
        $sstXml = str_replace('</sst>', $sst.'</sst>', $sstXml);

        $zip->addFromString($sheetPath, $sheetXml);
        $zip->addFromString('xl/sharedStrings.xml', $sstXml);
        $zip->close();

        $final = $target.'.xlsx';
        rename($target, $final);

        return $final;
    }
    // ------------------------------------------------------------------ AI help for the typed fields

    /**
     * Suggests declared names (English + Chinese), HS code and material for rows that miss them.
     * The CJ category is not guessed: it must match CJ's own Category List exactly.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{items: array<string, array<string, string>>, error: string}
     */
    public static function suggest(array $rows): array
    {
        $items = [];
        $error = '';
        $system = 'You prepare customs data for a CJ Dropshipping product import. Reply with JSON only: '
            .'{"items":[{"sku":"","declared_en":"","declared_cn":"","hs_code":"","material":""}]}. '
            .'declared_en: the plain generic product name for customs (max 100 characters, English only, no brand, no marketing words). '
            .'declared_cn: the same name in Simplified Chinese (max 50 characters). '
            .'hs_code: the 10-digit Chinese customs HS code as listed on hsbianma.com. '
            .'material: only words from this list: '.implode(', ', self::options()['materials'] ?: ['Cloth', 'Plastic', 'Metal', 'Leather']).', joined with " | " (for example "Metal | Plastic"); use the closest ones. '
            .'Keep the sku exactly as given. Answer for every sku.';

        foreach (array_chunk($rows, 12) as $chunk) {
            $list = [];
            foreach ($chunk as $row) {
                $list[] = ['sku' => $row['sku'], 'title' => $row['title'], 'description' => mb_substr((string) $row['description_source'], 0, 350)];
            }
            [$json, $err] = app(AiJsonClient::class)->ask($system, json_encode(['products' => $list], JSON_UNESCAPED_UNICODE), 3000);
            if (! is_array($json)) {
                $error = $err;

                continue;
            }
            foreach ((array) ($json['items'] ?? []) as $item) {
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }
                $items[$sku] = [
                    'declared_en' => mb_substr(trim((string) ($item['declared_en'] ?? '')), 0, 100),
                    'declared_cn' => mb_substr(trim((string) ($item['declared_cn'] ?? '')), 0, 50),
                    'hs_code' => preg_replace('/\D+/', '', (string) ($item['hs_code'] ?? '')) ?: '',
                    'material' => trim((string) ($item['material'] ?? '')),
                ];
            }
        }

        return ['items' => $items, 'error' => $items === [] ? ($error ?: 'AI returned nothing.') : ''];
    }
}
