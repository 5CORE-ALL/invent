<?php

namespace App\Support;

/**
 * Cleans rich text pasted from Google Docs / Word / a web page before it is stored and shown again.
 * Only formatting tags and a short list of harmless style properties survive; scripts, event handlers,
 * iframes, forms and javascript: links are dropped.
 */
final class RichTextSanitizer
{
    private const TAGS = [
        'p', 'br', 'div', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'del', 'sub', 'sup',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'a', 'blockquote', 'pre', 'code', 'hr',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'img', 'font',
    ];

    /** Tags removed together with everything inside them. */
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'link', 'meta', 'svg', 'math', 'head', 'title', 'noscript'];

    private const STYLE_PROPS = [
        'font-weight', 'font-style', 'text-decoration', 'text-align', 'color', 'background-color', 'font-size',
        'font-family', 'margin-left', 'padding-left', 'list-style-type', 'text-indent', 'line-height', 'vertical-align',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'border-color', 'border-style', 'border-width',
        'border-collapse', 'border-spacing', 'width', 'height', 'min-width', 'max-width', 'padding', 'padding-top', 'padding-right',
        'padding-bottom', 'padding-left', 'table-layout', 'text-transform', 'white-space',
    ];

    public static function clean(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="rt-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('rt-root');
        if ($root === null) {
            return '';
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /** True when the cleaned html has no text and no picture. */
    public static function isEmpty(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === ''
            && stripos($html, '<img') === false && stripos($html, '<hr') === false;
    }

    private static function walk(\DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $c) {
            $children[] = $c;
        }
        foreach ($children as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);

                continue;
            }
            self::walk($child);
            // Google Docs wraps a paste in <b style="font-weight:normal">: that is not bold text.
            $unwrapBold = in_array($tag, ['b', 'strong'], true) && preg_match('/font-weight\s*:\s*(normal|400)/i', $child->getAttribute('style'));
            if ($unwrapBold || ! in_array($tag, self::TAGS, true)) {
                // Unknown wrapper: keep its (already cleaned) content.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }
            self::cleanAttributes($child, $tag);
            if ($tag === 'img' && $child->getAttribute('src') === '') {
                $node->removeChild($child);
            }
        }
    }

    private static function cleanAttributes(\DOMElement $el, string $tag): void
    {
        $keep = [];
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            $value = trim($attr->value);
            if ($name === 'style') {
                $style = self::cleanStyle($value);
                if ($style !== '') {
                    $keep['style'] = $style;
                }
            } elseif ($tag === 'a' && $name === 'href') {
                if (preg_match('#^(https?://|mailto:|tel:|\#)#i', $value)) {
                    $keep['href'] = $value;
                }
            } elseif ($tag === 'img' && $name === 'src') {
                if (preg_match('#^https?://#i', $value) || preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=]+$#i', $value)) {
                    $keep['src'] = $value;
                }
            } elseif ($tag === 'img' && in_array($name, ['alt', 'width', 'height'], true)) {
                $keep[$name] = $value;
            } elseif (in_array($tag, ['td', 'th'], true) && in_array($name, ['colspan', 'rowspan'], true) && ctype_digit($value)) {
                $keep[$name] = $value;
            } elseif ($tag === 'table' && $name === 'data-bw' && in_array($value, ['0', '1', '2'], true)) {
                $keep[$name] = $value;
            } elseif ($tag === 'font' && in_array($name, ['color', 'size', 'face'], true)) {
                $keep[$name] = $value;
            }
        }
        foreach (iterator_to_array($el->attributes) as $attr) {
            $el->removeAttribute($attr->name);
        }
        foreach ($keep as $name => $value) {
            $el->setAttribute($name, $value);
        }
        if ($tag === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function cleanStyle(string $style): string
    {
        $out = [];
        foreach (explode(';', $style) as $decl) {
            $parts = explode(':', $decl, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $prop = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            if (! in_array($prop, self::STYLE_PROPS, true) || $val === '' || preg_match('/url\s*\(|expression|javascript|@import|[<>{}\\\\]/i', $val)) {
                continue;
            }
            $out[] = $prop.':'.$val;
        }

        return implode(';', $out);
    }
}
