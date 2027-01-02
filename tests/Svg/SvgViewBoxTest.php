<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Svg;

use Dskripchenko\PhpPdf\Pdf\Document as PdfDocument;
use Dskripchenko\PhpPdf\Svg\SvgRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The four numbers of a viewBox are separated by white space, by a comma, or
 * by both.
 */
final class SvgViewBoxTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function separators(): iterable
    {
        yield 'commas alone' => ['0,0,10,10'];
        yield 'commas and spaces' => ['0, 0, 10, 10'];
        yield 'a space before the comma' => ['0 ,0 ,10 ,10'];
        yield 'spaces around' => ['  0 0 10 10  '];
    }

    #[Test]
    #[DataProvider('separators')]
    public function a_viewbox_draws_as_the_one_with_single_spaces(string $viewBox): void
    {
        self::assertSame(self::draw('0 0 10 10'), self::draw($viewBox));
    }

    #[Test]
    public function the_size_of_the_box_sets_the_scale(): void
    {
        self::assertStringContainsString("0 100 m\n100 100 l\n", self::draw('0,0,10,10'));
    }

    private static function draw(string $viewBox): string
    {
        $page = PdfDocument::new()->addPage(customDimensionsPt: [100, 100]);
        SvgRenderer::render('<svg viewBox="'.$viewBox.'"><path fill="none" stroke="#000" d="M0 0L10 0"/></svg>', $page, 0, 0, 100, 100);

        return $page->rawContentStream()->toString();
    }
}
