<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Svg;

use Dskripchenko\PhpPdf\Pdf\Document as PdfDocument;
use Dskripchenko\PhpPdf\Svg\SvgRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Minifiers leave the separators out of the points of a shape and of the
 * arguments of a transform as they do out of path data.
 */
final class SvgCompactListsTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function shapes(): iterable
    {
        yield 'polyline, minus sign' => ['<polyline points="0 0 10-5 20 0"/>', '<polyline points="0 0 10 -5 20 0"/>'];
        yield 'polyline, second decimal point' => ['<polyline points=".5.5 10.5.5"/>', '<polyline points=".5 .5 10.5 .5"/>'];
        yield 'polygon' => ['<polygon points="10,10 90-5 50,90"/>', '<polygon points="10,10 90,-5 50,90"/>'];
        yield 'polyline under a transform' => [
            '<polyline transform="translate(1 1)" points="0 0 10-5 20 0"/>',
            '<polyline transform="translate(1 1)" points="0 0 10 -5 20 0"/>',
        ];
        yield 'translate' => ['<path transform="translate(10-5)" d="M0 0L10 0"/>', '<path transform="translate(10 -5)" d="M0 0L10 0"/>'];
        yield 'scale' => ['<path transform="scale(2-.5)" d="M0 0L10 0"/>', '<path transform="scale(2 -.5)" d="M0 0L10 0"/>'];
        yield 'rotate about a point' => ['<path transform="rotate(90 10-5)" d="M0 0L10 0"/>', '<path transform="rotate(90 10 -5)" d="M0 0L10 0"/>'];
        yield 'matrix' => ['<path transform="matrix(1 0 0 1 10-5)" d="M0 0L10 0"/>', '<path transform="matrix(1 0 0 1 10 -5)" d="M0 0L10 0"/>'];
        yield 'a list of transforms' => [
            '<path transform="translate(10-5)scale(2)" d="M0 0L10 0"/>',
            '<path transform="translate(10 -5) scale(2)" d="M0 0L10 0"/>',
        ];
    }

    #[Test]
    #[DataProvider('shapes')]
    public function a_compact_list_draws_as_the_spaced_one(string $compact, string $spaced): void
    {
        self::assertSame(self::draw($spaced), self::draw($compact));
    }

    #[Test]
    public function a_minus_sign_in_points_is_kept(): void
    {
        self::assertStringContainsString("0 100 m\n10 105 l\n20 100 l\n", self::draw('<polyline points="0 0 10-5 20 0"/>'));
    }

    #[Test]
    public function a_minus_sign_in_a_transform_is_kept(): void
    {
        self::assertStringContainsString("10 105 m\n20 105 l\n", self::draw('<path transform="translate(10-5)" d="M0 0L10 0"/>'));
    }

    private static function draw(string $shape): string
    {
        $page = PdfDocument::new()->addPage(customDimensionsPt: [100, 100]);
        SvgRenderer::render('<svg viewBox="0 0 100 100"><g fill="none" stroke="#000">'.$shape.'</g></svg>', $page, 0, 0, 100, 100);

        return $page->rawContentStream()->toString();
    }
}
