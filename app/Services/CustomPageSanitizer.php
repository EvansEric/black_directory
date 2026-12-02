<?php

namespace App\Services;

class CustomPageSanitizer
{
    public function sanitize(string $html): string
    {
        $clean = strip_tags(
            $html,
            '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><blockquote><a>'
        );

        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="custom-page-content">'.$clean.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('custom-page-content');

        foreach ($document->getElementsByTagName('*') as $node) {
            if ($node === $root) {
                continue;
            }

            if ($node->tagName === 'a') {
                $href = trim($node->getAttribute('href'));

                foreach (iterator_to_array($node->attributes) as $attribute) {
                    if ($attribute->name !== 'href') {
                        $node->removeAttributeNode($attribute);
                    }
                }

                if (! preg_match('#^https?://#i', $href) && ! str_starts_with($href, 'mailto:') && ! str_starts_with($href, 'tel:')) {
                    $node->removeAttribute('href');
                } else {
                    $node->setAttribute('rel', 'noopener noreferrer');
                    $node->setAttribute('target', '_blank');
                }

                continue;
            }

            while ($node->attributes->length > 0) {
                $node->removeAttributeNode($node->attributes->item(0));
            }
        }

        if (! $root) {
            return '';
        }

        $output = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $output .= $document->saveHTML($child);
        }

        return $output;
    }
}
