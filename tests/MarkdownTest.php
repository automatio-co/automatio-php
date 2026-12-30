<?php

declare(strict_types=1);

namespace Automatio\Tests;

use Automatio\Markdown;
use PHPUnit\Framework\TestCase;

final class MarkdownTest extends TestCase
{
    public function testBlocks(): void
    {
        $html = Markdown::toHtml("# Title\n\nOne **bold** `code`\n\n- a\n- b\n  more\n\n1. x\n\n| A | B |\n|---|---|\n| 1 | [s](https://s.example/a_(b)) |\n\n```\n<b>\n```\n> said");
        self::assertSame('<p><em>a b</em> 2*3*4 * x * <strong>b</strong></p>', Markdown::toHtml('*a b* 2*3*4 * x * **b**'));
        foreach (['<h2>Title</h2>', '<strong>bold</strong>', '<code>code</code>', '<ul><li>a</li><li>b<br>more</li></ul>', '<ol><li>x</li></ol>', '<th>A</th>', 'href="https://s.example/a_(b)"', '<pre><code>&lt;b&gt;</code></pre>', '<blockquote><p>said</p></blockquote>'] as $part) {
            self::assertStringContainsString($part, $html);
        }
    }

    /** @dataProvider attacks */
    #[\PHPUnit\Framework\Attributes\DataProvider('attacks')]
    public function testNothingInAnAnswerBecomesHtmlOfItsOwn(string $markdown): void
    {
        $html = Markdown::toHtml($markdown);
        $document = new \DOMDocument();
        self::assertTrue(@$document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>'));
        foreach ((new \DOMXPath($document))->query('//body//*') ?: [] as $node) {
            self::assertInstanceOf(\DOMElement::class, $node);
            self::assertContains($node->nodeName, ['h2', 'h3', 'h4', 'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'code', 'pre', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a']);
            foreach ($node->attributes ?? [] as $attribute) {
                self::assertContains($attribute->nodeName, ['href', 'target', 'rel']);
            }
            if ($node->hasAttribute('href')) {
                self::assertMatchesRegularExpression('~^https?://~i', $node->getAttribute('href'));
            }
        }
    }

    /** @return array<string, array{string}> */
    public static function attacks(): array
    {
        return [
            'tag' => ['<script>alert(1)</script><img src=x onerror=alert(1)>'],
            'script link' => ['[a](javascript:alert(1)) [b](data:text/html,x)'],
            'quote in address' => ['[a](https://a.example/"onmouseover="alert(1))'],
            'tag in label' => ['[<img src=x onerror=alert(1)>](https://a.example)'],
            'placeholder' => ["\x010\x02 [a](https://a.example) \x01" . "1\x02"],
            'table' => ["| <b onclick=x> | b |\n|---|---|\n| <svg/onload=x> | y |"],
            'code' => ["```\n</code></pre><script>1</script>\n```"],
            'picture' => ['![x](https://tracker.example/p.png) [![x](https://t.example/p.png)](https://a.example)'],
        ];
    }

    public function testClean(): void
    {
        self::assertSame(
            "[a](https://a.example) [b](#) [c](#) &lt;b>\n[d]: #\n[e]: https://e.example",
            Markdown::clean("[a](https://a.example) [b](javascript:alert(1) [c]( data:x)![p](https://t.example/p.png) <b>\n[d]: javascript:1\n[e]: https://e.example")
        );
    }

    public function testTitle(): void
    {
        self::assertSame('A & B', Markdown::title("\n# A & **B** #\n\nText"));
        self::assertSame('Text', Markdown::withoutTitle("\n# A & **B** #\n\nText"));
        self::assertSame('', Markdown::title("Text\n# Later"));
        self::assertSame("Text\n# Later", Markdown::withoutTitle("Text\n# Later"));
    }
}
