<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

class RichTextSanitizer
{
    /**
     * Tags HTML permitidas no corpo do texto de apoio.
     *
     * @var array<int, string>
     */
    private const ALLOWED_TAGS = [
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'u',
        's',
        'del',
        'a',
        'table',
        'thead',
        'tbody',
        'tfoot',
        'tr',
        'th',
        'td',
        'colgroup',
        'col',
    ];

    /**
     * Tags cujo conteúdo interno também deve ser removido por segurança.
     *
     * @var array<int, string>
     */
    private const DROP_WITH_CONTENT_TAGS = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'noscript',
        'template',
    ];

    /**
     * Tags HTML permitidas nas respostas dissertativas dos estudantes.
     *
     * @var array<int, string>
     */
    private const ESSAY_ALLOWED_TAGS = [
        'p',
        'br',
        'h1',
        'h2',
        'h3',
        'strong',
        'b',
        'em',
        'i',
        'u',
        's',
        'del',
    ];

    /**
     * Tags que aceitam alinhamento de texto nas respostas dissertativas.
     *
     * @var array<int, string>
     */
    private const ALIGNABLE_TAGS = ['p', 'h1', 'h2', 'h3'];

    /**
     * Sanitiza HTML vindo do editor de texto complexo usando lista branca estrita.
     */
    public static function sanitize(?string $html, bool $essayMode = false): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        // Texto puro legado sem tags HTML: preserva intacto ou sanitiza normalmente
        if (! self::containsHtmlTags($html)) {
            $trimmed = trim($html);

            return $trimmed === '' ? null : $html;
        }

        $previousErrorSetting = libxml_use_internal_errors(true);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__sanitize_root">'.$html.'</div></body></html>';
        $doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorSetting);

        $root = $doc->getElementById('__sanitize_root');
        if (! $root) {
            return null;
        }

        self::sanitizeChildren($root, $doc, $essayMode);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $doc->saveHTML($child);
        }

        $plainCheck = trim(str_replace("\xC2\xA0", ' ', strip_tags($output)));
        if ($plainCheck === '') {
            return null;
        }

        return $output;
    }

    /**
     * Sanitiza HTML de resposta dissertativa permitindo títulos, subtítulos e alinhamento seguro.
     */
    public static function sanitizeEssay(?string $html): ?string
    {
        return self::sanitize($html, true);
    }

    /**
     * Converte texto legado ou HTML dissertativo sanitizado em HTML pronto para exibição.
     */
    public static function toEssayHtml(?string $content): string
    {
        if ($content === null || trim($content) === '') {
            return '';
        }

        if (! self::containsHtmlTags($content)) {
            return self::toHtml($content);
        }

        return self::sanitizeEssay($content) ?? '';
    }

    /**
     * Converte texto legado (texto puro) ou HTML sanitizado em HTML pronto para exibição.
     */
    public static function toHtml(?string $content): string
    {
        if ($content === null || trim($content) === '') {
            return '';
        }

        if (! self::containsHtmlTags($content)) {
            $lines = preg_split("/\r\n|\n|\r/", $content) ?: [$content];
            $paragraphs = array_map(
                fn (string $line): string => $line === '' ? '<p><br></p>' : '<p>'.e($line).'</p>',
                $lines
            );

            return implode('', $paragraphs);
        }

        return self::sanitize($content) ?? '';
    }

    /**
     * Verifica se a string contém marcações HTML conhecidas.
     */
    public static function containsHtmlTags(string $content): bool
    {
        return (bool) preg_match('/<\s*\/?\s*[a-z][a-z0-9]*(\s+[^>]*)?>/i', $content);
    }

    private static function sanitizeChildren(DOMNode $parent, DOMDocument $doc, bool $essayMode = false): void
    {
        $allowedTags = $essayMode ? self::ESSAY_ALLOWED_TAGS : self::ALLOWED_TAGS;
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);

                continue;
            }

            if ($node->nodeType !== XML_ELEMENT_NODE || ! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT_TAGS, true)) {
                $parent->removeChild($node);

                continue;
            }

            // Normaliza <div> para <p> mantendo os filhos
            if ($tag === 'div') {
                $p = $doc->createElement('p');
                if ($essayMode) {
                    $align = self::extractSafeTextAlign($node->getAttribute('style'));
                    if ($align !== null) {
                        $p->setAttribute('style', "text-align: {$align}");
                    }
                }
                while ($node->firstChild) {
                    $p->appendChild($node->firstChild);
                }
                $parent->replaceChild($p, $node);
                self::sanitizeChildren($p, $doc, $essayMode);

                continue;
            }

            if (! in_array($tag, $allowedTags, true)) {
                // Desembrulha o conteúdo seguro de tags não listadas (ex: span, font)
                self::sanitizeChildren($node, $doc, $essayMode);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            // Limpa todos os atributos de tags comuns; valida <a> ou style="text-align: ..." em modo dissertativo
            if ($tag === 'a' && ! $essayMode) {
                $href = trim($node->getAttribute('href'));
                $safeHref = self::sanitizeUrl($href);

                // Remove todos os atributos atuais
                while ($node->attributes->length > 0) {
                    $node->removeAttributeNode($node->attributes->item(0));
                }

                if ($safeHref === null) {
                    self::sanitizeChildren($node, $doc, $essayMode);
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);

                    continue;
                }

                $node->setAttribute('href', $safeHref);
                $node->setAttribute('target', '_blank');
                $node->setAttribute('rel', 'noopener noreferrer');
            } else {
                $safeAlign = ($essayMode && in_array($tag, self::ALIGNABLE_TAGS, true))
                    ? self::extractSafeTextAlign($node->getAttribute('style'))
                    : null;

                $colspan = null;
                $rowspan = null;
                if (! $essayMode && in_array($tag, ['td', 'th'], true)) {
                    $rawColspan = (int) $node->getAttribute('colspan');
                    $rawRowspan = (int) $node->getAttribute('rowspan');
                    $colspan = $rawColspan > 1 ? min(20, $rawColspan) : null;
                    $rowspan = $rawRowspan > 1 ? min(20, $rawRowspan) : null;
                }

                while ($node->attributes->length > 0) {
                    $node->removeAttributeNode($node->attributes->item(0));
                }

                if ($safeAlign !== null) {
                    $node->setAttribute('style', "text-align: {$safeAlign}");
                }
                if ($colspan !== null) {
                    $node->setAttribute('colspan', (string) $colspan);
                }
                if ($rowspan !== null) {
                    $node->setAttribute('rowspan', (string) $rowspan);
                }
            }

            self::sanitizeChildren($node, $doc, $essayMode);
        }
    }

    private static function extractSafeTextAlign(string $style): ?string
    {
        if ($style === '') {
            return null;
        }

        if (preg_match('/text-align\s*:\s*(left|center|right|justify)\b/i', $style, $matches)) {
            return strtolower($matches[1]);
        }

        return null;
    }

    private static function sanitizeUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        // Remove caracteres de controle e espaços invisíveis usados para ofuscar esquemas
        $cleaned = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';
        if ($cleaned === '') {
            return null;
        }

        $parsed = parse_url($cleaned);
        if ($parsed === false || empty($parsed['scheme'])) {
            return null;
        }

        $scheme = strtolower($parsed['scheme']);
        if (! in_array($scheme, ['http', 'https', 'mailto'], true)) {
            return null;
        }

        return $url;
    }
}
