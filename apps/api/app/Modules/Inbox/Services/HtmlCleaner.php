<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans email HTML before it is stored: no scripts, styles, forms, frames or
 * event handlers, and no remote images (they track when an email is opened
 * and leak the reader's IP address). Links open in a new tab without a
 * referrer. The web app also shows the result in a sandboxed frame.
 */
final class HtmlCleaner
{
    private ?HtmlSanitizer $sanitizer = null;

    public function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }
        $clean = trim($this->sanitizer()->sanitize($html));

        return $clean !== '' ? $clean : null;
    }

    /** Plain text from HTML, for snippets and replies. */
    public function text(?string $html): string
    {
        if ($html === null) {
            return '';
        }
        $html = (string) preg_replace('/<(br|\/p|\/div|\/li|\/tr|\/h[1-6])\b[^>]*>/i', "\n", $html);

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    private function sanitizer(): HtmlSanitizer
    {
        return $this->sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->blockElement('img')
                ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowRelativeLinks(false)
                ->allowMediaSchemes([])
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->forceAttribute('a', 'target', '_blank')
                ->withMaxInputLength(2_000_000),
        );
    }
}
