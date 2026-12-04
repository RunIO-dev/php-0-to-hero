<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use Tools\Epub;
use Tools\Run;

final class EpubTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/p0h-epub-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        Run::remove($this->dir);
    }

    public function testAChapterBecomesWellFormedXhtml(): void
    {
        $page = Epub::xhtml('Arrays & maps', '<p>a<br>b &amp; <code>&lt;?php</code><figure><pre><span class=hl-keyword>echo</span></pre></figure>', 'en');

        $doc = new \DOMDocument();
        self::assertTrue($doc->loadXML($page), 'an XML parser reads it');
        self::assertStringContainsString('<br />', $page);
        self::assertStringContainsString('<span class="hl-keyword">echo</span>', $page);
        self::assertStringContainsString('<title>Arrays &amp; maps</title>', $page);
    }

    public function testTheSameBookAlwaysGetsTheSameIdentifier(): void
    {
        $id = Epub::identifier('PHP 0 to Hero', 'en');

        self::assertSame($id, Epub::identifier('PHP 0 to Hero', 'en'));
        self::assertNotSame($id, Epub::identifier('PHP 0 to Hero', 'de'));
        self::assertMatchesRegularExpression('/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
    }

    public function testThePackageListsEveryChapterInReadingOrder(): void
    {
        $chapters = [[1, 'What is PHP', '01-what-is-php', '<p>One</p>'], [2, 'Installing', '02-installing-php', '<p>Two</p>']];
        Epub::write($this->dir, 'en', 'PHP 0 to Hero', ['name' => 'A. Author', 'homepage' => 'https://example.org'], '2026-11-23', '<h1>Title</h1>', $chapters, 'body {}');

        self::assertSame('application/epub+zip', file_get_contents("$this->dir/mimetype"));
        $opf = (string) file_get_contents("$this->dir/OEBPS/content.opf");
        foreach (['content.opf', 'nav.xhtml', 'toc.ncx', 'cover.xhtml', 'title.xhtml', '01-what-is-php.xhtml', '02-installing-php.xhtml'] as $file) {
            self::assertTrue((new \DOMDocument())->loadXML((string) file_get_contents("$this->dir/OEBPS/$file")), "$file is well-formed");
        }
        self::assertLessThan(strpos($opf, '<itemref idref="x02-installing-php"/>'), strpos($opf, '<itemref idref="x01-what-is-php"/>'));
        self::assertStringContainsString('<dc:creator>A. Author</dc:creator>', $opf);
        self::assertStringContainsString('properties="cover-image"', $opf);
        self::assertStringContainsString('<a href="02-installing-php.xhtml">2. Installing</a>', (string) file_get_contents("$this->dir/OEBPS/nav.xhtml"));
    }
}
