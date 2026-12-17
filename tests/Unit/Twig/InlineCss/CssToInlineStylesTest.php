<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Twig\InlineCss;

use DOMDocument;
use DR\Review\Tests\AbstractTestCase;
use DR\Review\Twig\InlineCss\CssToInlineStyles;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(CssToInlineStyles::class)]
class CssToInlineStylesTest extends AbstractTestCase
{
    public function testCreateDomDocumentFromHtml(): void
    {
        $html = '<html><body></body></html>';

        $method   = new ReflectionMethod(CssToInlineStyles::class, 'createDomDocumentFromHtml');
        $document = $method->invoke(new CssToInlineStyles(), $html);

        static::assertInstanceOf(DOMDocument::class, $document);
        static::assertFalse($document->formatOutput);
        static::assertTrue($document->preserveWhiteSpace);
    }
}
