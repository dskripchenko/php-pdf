<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Pdf\Merge;

use Dskripchenko\PhpPdf\Pdf\Document as PdfDocument;
use Dskripchenko\PhpPdf\Pdf\Merge\PdfMerger;
use Dskripchenko\PhpPdf\Pdf\Merge\PdfSource;
use Dskripchenko\PhpPdf\Pdf\Reader\PdfDictionary;
use Dskripchenko\PhpPdf\Pdf\Reader\PdfReference;
use Dskripchenko\PhpPdf\Pdf\Reader\ReaderDocument;
use Dskripchenko\PhpPdf\Pdf\StandardFont;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Objects shared by several pages of one source (fonts, images) must be
 * copied into the merged output once, not once per page.
 */
final class MergeSharedResourcesTest extends TestCase
{
    /** @param list<string> $labels */
    private function pdf(array $labels): string
    {
        $pdf = new PdfDocument();
        foreach ($labels as $label) {
            $page = $pdf->addPage(customDimensionsPt: [400.0, 600.0]);
            $page->showText($label, 40, 300, StandardFont::Helvetica, 14);
        }
        return $pdf->toBytes();
    }

    /** @return list<int> object numbers of the fonts referenced from $resources */
    private function fontRefs(ReaderDocument $doc, mixed $resources): array
    {
        $resources = $doc->deref($resources);
        self::assertInstanceOf(PdfDictionary::class, $resources);
        $fonts = $doc->deref($resources->get('Font'));
        self::assertInstanceOf(PdfDictionary::class, $fonts);
        $refs = [];
        foreach ($fonts->all() as $font) {
            self::assertInstanceOf(PdfReference::class, $font);
            $refs[] = $font->number;
        }
        self::assertNotSame([], $refs);
        return $refs;
    }

    #[Test]
    public function pages_of_one_source_share_imported_fonts(): void
    {
        $src = PdfSource::fromBytes($this->pdf(['P1', 'P2', 'P3']));
        $out = ReaderDocument::fromBytes(PdfMerger::create()->append($src)->toBytes());

        $first = $this->fontRefs($out, $out->pages()[0]->dict->get('Resources'));
        foreach ([1, 2] as $i) {
            self::assertSame($first, $this->fontRefs($out, $out->pages()[$i]->dict->get('Resources')));
        }
    }

    #[Test]
    public function returning_to_an_earlier_source_reuses_its_imported_fonts(): void
    {
        $a = PdfSource::fromBytes($this->pdf(['A1', 'A2']));
        $b = PdfSource::fromBytes($this->pdf(['B1']));
        $bytes = PdfMerger::create()->append($a, [1])->append($b)->append($a, [2])->toBytes();
        $out = ReaderDocument::fromBytes($bytes);

        $fontsA = $this->fontRefs($out, $out->pages()[0]->dict->get('Resources'));
        $fontsB = $this->fontRefs($out, $out->pages()[1]->dict->get('Resources'));
        self::assertSame($fontsA, $this->fontRefs($out, $out->pages()[2]->dict->get('Resources')));
        self::assertNotSame($fontsA, $fontsB, 'different sources keep separate copies');
    }

    #[Test]
    public function stamps_from_one_source_share_imported_fonts(): void
    {
        $base = PdfSource::fromBytes($this->pdf(['Base1', 'Base2']));
        $overlay = PdfSource::fromBytes($this->pdf(['Over1', 'Over2']));
        $bytes = PdfMerger::create()
            ->append($base)
            ->stamp($overlay, page: 1, onPages: [1])
            ->stamp($overlay, page: 2, onPages: [2])
            ->toBytes();
        $out = ReaderDocument::fromBytes($bytes);

        $formFonts = [];
        foreach ([0, 1] as $i) {
            $resources = $out->deref($out->pages()[$i]->dict->get('Resources'));
            self::assertInstanceOf(PdfDictionary::class, $resources);
            $xobjs = $out->deref($resources->get('XObject'));
            self::assertInstanceOf(PdfDictionary::class, $xobjs);
            $form = $out->deref(array_values($xobjs->all())[0]);
            $formFonts[] = $this->fontRefs($out, $form->dict->get('Resources'));
        }
        self::assertSame($formFonts[0], $formFonts[1]);
    }

    #[Test]
    public function merged_output_does_not_grow_with_page_count(): void
    {
        $labels = array_map(static fn (int $i): string => "Page {$i}", range(1, 20));
        $src = $this->pdf($labels);
        $merged = PdfMerger::create()
            ->append(PdfSource::fromBytes($src))
            ->append(PdfSource::fromBytes($src))
            ->toBytes();

        // Font objects: one per source, not one per page.
        self::assertSame(2, substr_count($merged, '/BaseFont'));
    }
}
