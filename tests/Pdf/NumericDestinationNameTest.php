<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Pdf;

use Dskripchenko\PhpPdf\Document;
use Dskripchenko\PhpPdf\Pdf\Document as PdfDocument;
use Dskripchenko\PhpPdf\Pdf\Reader\ReaderDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NumericDestinationNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function integerNames(): iterable
    {
        yield 'one' => ['1'];
        yield 'zero' => ['0'];
        yield 'negative' => ['-3'];
        yield 'large' => ['2026'];
    }

    #[Test]
    #[DataProvider('integerNames')]
    public function an_integer_like_name_is_written_as_a_string(string $name): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $page = $pdf->addPage();
        $pdf->registerDestination($name, $page, 56.0, 700.0);
        $page->addInternalLink(56, 600, 100, 14, $name);

        $bytes = $pdf->toBytes();

        self::assertMatchesRegularExpression(
            '@/Names \[\('.preg_quote($name, '@').'\) \[\d+ 0 R /XYZ 56 700 0\]\]@',
            $bytes,
        );
        self::assertStringContainsString('/Dest ('.$name.')', $bytes);
        self::assertArrayHasKey($name, ReaderDocument::fromBytes($bytes)->namedDestinations());
    }

    #[Test]
    public function integer_like_and_other_names_sort_as_strings(): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $page = $pdf->addPage();
        foreach (['b', '10', 'a', '2', '01'] as $name) {
            $pdf->registerDestination($name, $page, 0, 700);
        }

        $bytes = $pdf->toBytes();

        self::assertSame(1, preg_match('@/Dests \d+ 0 R@', $bytes));
        self::assertSame(1, preg_match('@/Names \[(.*?)\] >>@', $bytes, $m));
        preg_match_all('@\(([^)]*)\) \[@', $m[1], $names);
        self::assertSame(['01', '10', '2', 'a', 'b'], $names[1]);
    }

    #[Test]
    public function a_heading_with_an_integer_id_renders_from_html(): void
    {
        $html = '<h2 id="1">1. Abschnitt</h2><p><a href="#1">Zum ersten Abschnitt</a></p>';

        $bytes = Document::fromHtml($html)->toBytes();

        self::assertStringStartsWith('%PDF-', $bytes);
        self::assertArrayHasKey('1', ReaderDocument::fromBytes($bytes)->namedDestinations());
    }
}
