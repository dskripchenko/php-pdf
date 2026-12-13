<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Layout;

use Dskripchenko\PhpPdf\Document;
use Dskripchenko\PhpPdf\Element\Cell;
use Dskripchenko\PhpPdf\Element\Field;
use Dskripchenko\PhpPdf\Element\Footnote;
use Dskripchenko\PhpPdf\Element\Hyperlink;
use Dskripchenko\PhpPdf\Element\Paragraph;
use Dskripchenko\PhpPdf\Element\Row;
use Dskripchenko\PhpPdf\Element\Run;
use Dskripchenko\PhpPdf\Element\Table;
use Dskripchenko\PhpPdf\Font\Ttf\TtfFile;
use Dskripchenko\PhpPdf\Layout\Engine;
use Dskripchenko\PhpPdf\Pdf\PdfFont;
use Dskripchenko\PhpPdf\Section;
use Dskripchenko\PhpPdf\Style\Alignment;
use Dskripchenko\PhpPdf\Style\ParagraphStyle;
use Dskripchenko\PhpPdf\Style\RunStyle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A page total shown only in headers and footers is drawn again in place
 * once the count is known, instead of laying the document out twice. The
 * result must be the bytes a full second pass gives.
 */
final class PageTotalRedrawTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): Document, bool, int}>
     */
    public static function documents(): iterable
    {
        $pageOf = fn (?RunStyle $style = null) => [new Run('Page ', $style), Field::page($style), new Run(' of ', $style), Field::totalPages($style)];
        $footer = fn () => [new Paragraph($pageOf(), new ParagraphStyle(alignment: Alignment::Center))];
        $section = fn (array $extra = []) => new Section(...[self::filler(120), ...$extra]);

        yield 'centred footer' => [fn () => new Document($section(['footerBlocks' => $footer()])), false, 1];
        yield 'right-aligned header, embedded font' => [
            fn () => new Document($section(['headerBlocks' => [new Paragraph($pageOf(), new ParagraphStyle(alignment: Alignment::End))]])),
            true,
            1,
        ];
        yield 'first-page footer' => [
            fn () => new Document($section([
                'footerBlocks' => $footer(),
                'firstPageFooterBlocks' => [new Paragraph([new Run('Cover · '), Field::totalPages(), new Run(' pages')])],
            ])),
            false,
            1,
        ];
        yield 'two sections' => [
            fn () => new Document($section(['footerBlocks' => $footer()]), additionalSections: [new Section(self::filler(60), footerBlocks: $footer())]),
            false,
            1,
        ];
        yield 'tagged' => [fn () => new Document($section(['footerBlocks' => $footer()]), tagged: true), false, 1];
        yield 'watermark' => [fn () => new Document($section(['footerBlocks' => $footer(), 'watermarkText' => 'DRAFT'])), false, 1];
        yield 'table in the footer' => [
            fn () => new Document($section(['footerBlocks' => [new Table([new Row([
                new Cell([new Paragraph([new Run('ACME Ltd.')])]),
                new Cell([new Paragraph($pageOf())]),
            ])])]])),
            false,
            1,
        ];
        yield 'footnotes at the page foot' => [
            fn () => new Document(new Section(
                array_map(
                    fn (int $i) => new Paragraph([new Run("Paragraph $i with a note."), new Footnote("Note $i.")]),
                    range(1, 80),
                ),
                footerBlocks: $footer(),
                footnotesAtPageFoot: true,
            )),
            false,
            1,
        ];
        yield 'footer taller with the stand-in than the total' => [
            fn () => new Document($section(['footerBlocks' => [new Paragraph([
                new Run(str_repeat('x', 30).' ', new RunStyle(sizePt: 30)),
                Field::totalPages(new RunStyle(sizePt: 30)),
            ])]])),
            false,
            2,
        ];
        yield 'total in the body' => [
            fn () => new Document(new Section([new Paragraph([new Run('This document has '), Field::totalPages(), new Run(' pages.')]), ...self::filler(120)], footerBlocks: $footer())),
            false,
            2,
        ];
        yield 'link beside the total' => [
            fn () => new Document($section(['footerBlocks' => [new Paragraph([Hyperlink::external('https://example.com', [new Run('Site')]), new Run(' · '), Field::totalPages()])]])),
            false,
            2,
        ];
    }

    /**
     * @param  \Closure(): Document  $document
     */
    #[Test]
    #[DataProvider('documents')]
    public function redraw_gives_the_bytes_of_a_second_pass(\Closure $document, bool $embeddedFont, int $passes): void
    {
        $redrawn = $this->engine($embeddedFont);
        $twoPass = $this->engine($embeddedFont);
        (new \ReflectionProperty(Engine::class, 'redrawPageTotals'))->setValue($twoPass, false);

        $bytes = self::withoutTimestamps($document()->toBytes($redrawn));

        self::assertSame($passes, (new \ReflectionProperty(Engine::class, 'passes'))->getValue($redrawn));
        self::assertGreaterThan(2, substr_count($bytes, '/Type /Page '));
        self::assertSame(self::withoutTimestamps($document()->toBytes($twoPass)), $bytes);
    }

    private function engine(bool $embeddedFont): Engine
    {
        if (! $embeddedFont) {
            return new Engine(compressStreams: false);
        }
        $path = __DIR__.'/../../.cache/fonts/liberation-fonts-ttf-2.1.5/LiberationSans-Regular.ttf';
        if (! is_readable($path)) {
            self::markTestSkipped('Liberation Sans not cached.');
        }

        return new Engine(defaultFont: new PdfFont(TtfFile::fromFile($path)), compressStreams: false);
    }

    /** @return list<Paragraph> */
    private static function filler(int $count): array
    {
        return array_map(
            fn (int $i) => new Paragraph([new Run("Paragraph $i with words enough to wrap now and then across the width of the page.")]),
            range(1, $count),
        );
    }

    private static function withoutTimestamps(string $bytes): string
    {
        return (string) preg_replace(
            ['@/(CreationDate|ModDate) \(D:[^)]*\)@', '@/ID \[<[0-9A-Fa-f]+> ?<[0-9A-Fa-f]+>\]@'],
            ['/$1 ()', '/ID []'],
            $bytes,
        );
    }
}
