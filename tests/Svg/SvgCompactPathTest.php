<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Svg;

use Dskripchenko\PhpPdf\Pdf\Document as PdfDocument;
use Dskripchenko\PhpPdf\Svg\SvgRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Minifiers and icon sets leave out every separator SVG does not need.
 */
final class SvgCompactPathTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function paths(): iterable
    {
        yield 'minus sign' => ['M10 20l10-5-3-4', 'M 10 20 l 10 -5 -3 -4'];
        yield 'second decimal point' => ['M.5.5l1.25.75', 'M .5 .5 l 1.25 .75'];
        yield 'plus sign' => ['M1+2L30+40', 'M 1 2 L 30 40'];
        yield 'exponent' => ['M1e1.5L2E+1-5e-1', 'M 10 .5 L 20 -.5'];
        yield 'arc flags' => ['M15 12a3 3 0 11-6 0 3 3 0 016 0z', 'M 15 12 a 3 3 0 1 1 -6 0 a 3 3 0 0 1 6 0 z'];
        yield 'arc flags before a decimal' => ['M1 1A2 2 0 01.5.5', 'M 1 1 A 2 2 0 0 1 .5 .5'];
    }

    #[Test]
    #[DataProvider('paths')]
    public function a_compact_path_draws_as_the_spaced_one(string $compact, string $spaced): void
    {
        self::assertSame(self::draw($spaced), self::draw($compact));
    }

    #[Test]
    public function a_minus_sign_is_kept(): void
    {
        self::assertStringContainsString("10 80 m\n20 85 l\n", self::draw('M10 20l10-5'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function cutArcs(): iterable
    {
        yield 'an arc without its last number' => ['M0 0a5 5 0 0 1 10', 'M0 0'];
        yield 'the same, compact' => ['M0 0a5 5 0 01-10', 'M0 0'];
        yield 'a run of digits is one number' => ['M0 0a1111111111', 'M0 0'];
        yield 'the second arc is cut' => ['M0 0a5 5 0 0 1 10 0 5 5 0 0 1 10', 'M0 0a5 5 0 0 1 10 0'];
    }

    #[Test]
    #[DataProvider('cutArcs')]
    public function an_arc_that_is_cut_short_is_dropped(string $cut, string $whole): void
    {
        self::assertSame(self::draw($whole), self::draw($cut));
    }

    private static function draw(string $d): string
    {
        $page = PdfDocument::new()->addPage(customDimensionsPt: [100, 100]);
        SvgRenderer::render('<svg viewBox="0 0 100 100"><path fill="none" stroke="#000" d="'.$d.'"/></svg>', $page, 0, 0, 100, 100);

        return $page->rawContentStream()->toString();
    }
}
