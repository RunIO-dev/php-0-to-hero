<?php

declare(strict_types=1);

namespace Tools;

use Dom\HTMLDocument;

/**
 * The ebook (EPUB 3, for KDP and other stores): the short edition's chapters as XHTML, unzipped.
 * tools/book writes the folder; tools/epub adds the cover image, zips it and checks it with epubcheck.
 *
 *   mimetype, META-INF/container.xml
 *   OEBPS/content.opf      metadata, the files, the reading order
 *   OEBPS/nav.xhtml        the contents (EPUB 3), and toc.ncx for older readers
 *   OEBPS/cover.xhtml      the cover image (cover.png, made by tools/epub from cover-ebook.html)
 *   OEBPS/title.xhtml      title page and imprint
 *   OEBPS/NN-slug.xhtml    one file per chapter
 *   OEBPS/epub.css         tools/epub.css: plain CSS, no variables or flex, which e-readers ignore
 */
final class Epub
{
    public const COVER = 'cover.png';

    /**
     * @param list<array{int, string, string, string}> $chapters number, title, slug, the chapter's HTML
     * @param array{name: string, homepage: string} $author
     */
    public static function write(string $dir, string $lang, string $title, array $author, string $date, string $titlePage, array $chapters, string $css): void
    {
        Run::remove($dir);
        mkdir("$dir/META-INF", 0777, true);
        mkdir("$dir/OEBPS");
        file_put_contents("$dir/mimetype", 'application/epub+zip');
        file_put_contents("$dir/META-INF/container.xml", <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">
              <rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles>
            </container>

            XML);
        file_put_contents("$dir/OEBPS/epub.css", $css);
        file_put_contents("$dir/OEBPS/cover.xhtml", self::xhtml($title, '<section epub:type="cover" class="cover-image"><img src="' . self::COVER . '" alt="' . htmlspecialchars($title, ENT_QUOTES) . '"/></section>', $lang));
        file_put_contents("$dir/OEBPS/title.xhtml", self::xhtml($title, $titlePage, $lang));
        foreach ($chapters as [, $name, $slug, $html]) {
            file_put_contents("$dir/OEBPS/$slug.xhtml", self::xhtml("$name · $title", $html, $lang));
        }
        file_put_contents("$dir/OEBPS/nav.xhtml", self::nav($title, $lang, $chapters));
        $id = self::identifier($title, $lang);
        file_put_contents("$dir/OEBPS/toc.ncx", self::ncx($title, $id, $chapters));
        file_put_contents("$dir/OEBPS/content.opf", self::opf($title, $lang, $author, $date, $id, $chapters));
    }

    /** An XHTML page from an HTML fragment: parsed as HTML5, written as XML, so it is well-formed. */
    public static function xhtml(string $title, string $body, string $lang): string
    {
        $doc = HTMLDocument::createFromString('<!doctype html><html><head><title></title></head><body>' . $body . '</body></html>', LIBXML_NOERROR);
        $xml = $doc->saveXml($doc->body) ?: throw new \RuntimeException("$title: the page could not be written as XHTML");
        $xml = (string) preg_replace('~^<body xmlns="http://www.w3.org/1999/xhtml">~', '<body>', $xml);
        $dir = $lang === 'ar' ? ' dir="rtl"' : '';
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_XML1);

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <!DOCTYPE html>
            <html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" lang="$lang" xml:lang="$lang"$dir>
            <head><meta charset="UTF-8"/><title>$title</title><link rel="stylesheet" type="text/css" href="epub.css"/></head>
            $xml
            </html>

            XML;
    }

    /** The same book always gets the same identifier, so a store sees a new edition as an update. */
    public static function identifier(string $title, string $lang): string
    {
        $h = sha1("$title/$lang");

        return sprintf('urn:uuid:%s-%s-5%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), dechex(8 | (hexdec($h[16]) & 3)) . substr($h, 17, 3), substr($h, 20, 12));
    }

    /** @param list<array{int, string, string, string}> $chapters */
    private static function nav(string $title, string $lang, array $chapters): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_XML1);
        $items = implode("\n", array_map(static fn(array $c): string => sprintf('<li><a href="%s.xhtml">%d. %s</a></li>', $c[2], $c[0], $e($c[1])), $chapters));
        $first = $chapters[0][2] ?? 'title';
        $contents = $e(Book::word('contents', $lang));

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <!DOCTYPE html>
            <html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" lang="$lang" xml:lang="$lang">
            <head><meta charset="UTF-8"/><title>{$e($title)}</title><link rel="stylesheet" type="text/css" href="epub.css"/></head>
            <body>
            <nav epub:type="toc" id="toc"><h1>$contents</h1>
            <ol>
            $items
            </ol>
            </nav>
            <nav epub:type="landmarks" hidden="hidden"><ol>
            <li><a epub:type="cover" href="cover.xhtml">Cover</a></li>
            <li><a epub:type="toc" href="nav.xhtml">$contents</a></li>
            <li><a epub:type="bodymatter" href="$first.xhtml">{$e($chapters[0][1] ?? $title)}</a></li>
            </ol></nav>
            </body>
            </html>

            XML;
    }

    /** @param list<array{int, string, string, string}> $chapters */
    private static function ncx(string $title, string $id, array $chapters): string
    {
        $points = '';
        foreach ($chapters as $i => [$number, $name, $slug]) {
            $points .= sprintf('<navPoint id="c%d" playOrder="%d"><navLabel><text>%d. %s</text></navLabel><content src="%s.xhtml"/></navPoint>' . "\n", $number, $i + 1, $number, htmlspecialchars($name, ENT_QUOTES | ENT_XML1), $slug);
        }
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_XML1);

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1">
            <head><meta name="dtb:uid" content="$id"/></head>
            <docTitle><text>$title</text></docTitle>
            <navMap>
            $points</navMap>
            </ncx>

            XML;
    }

    /**
     * @param array{name: string, homepage: string} $author
     * @param list<array{int, string, string, string}> $chapters
     */
    private static function opf(string $title, string $lang, array $author, string $date, string $id, array $chapters): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_XML1);
        $items = '';
        $spine = '';
        foreach ($chapters as [, , $slug]) {
            $items .= sprintf('<item id="x%s" href="%s.xhtml" media-type="application/xhtml+xml"/>' . "\n", $slug, $slug);
            $spine .= sprintf('<itemref idref="x%s"/>' . "\n", $slug);
        }
        $cover = self::COVER;
        $rights = $e(Book::word('licence', $lang));

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="id" xml:lang="$lang">
            <metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
            <dc:identifier id="id">$id</dc:identifier>
            <dc:title>{$e($title)}</dc:title>
            <dc:creator>{$e($author['name'])}</dc:creator>
            <dc:language>$lang</dc:language>
            <dc:date>$date</dc:date>
            <dc:rights>$rights</dc:rights>
            <dc:description>{$e(Book::word('subtitle', $lang))}</dc:description>
            <meta property="dcterms:modified">{$date}T00:00:00Z</meta>
            <meta name="cover" content="cover-image"/>
            </metadata>
            <manifest>
            <item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>
            <item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>
            <item id="css" href="epub.css" media-type="text/css"/>
            <item id="cover-image" href="$cover" media-type="image/png" properties="cover-image"/>
            <item id="cover" href="cover.xhtml" media-type="application/xhtml+xml"/>
            <item id="title" href="title.xhtml" media-type="application/xhtml+xml"/>
            $items</manifest>
            <spine toc="ncx">
            <itemref idref="cover" linear="no"/>
            <itemref idref="title"/>
            <itemref idref="nav"/>
            $spine</spine>
            </package>

            XML;
    }
}
