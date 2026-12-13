<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Tests\Pdf;

use Dskripchenko\PhpPdf\Pdf\Document as PdfDocument;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Struct elements can carry an attribute object (/A, ISO 32000-1 §14.8.5).
 * PDF/UA needs one on table header cells: a TH without /Scope (or
 * /Headers and IDs) fails ISO 14289-1 §7.5.
 */
final class StructAttributesTest extends TestCase
{
    #[Test]
    public function a_leaf_writes_its_attribute_object(): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $pdf->enableTagged();
        $page = $pdf->addPage();
        $pdf->beginStructContainer('Table', $page);
        $pdf->beginStructContainer('TR', $page);
        $mcid = $page->nextMcid();
        $pdf->addStructElement('TH', $mcid, $page, attributes: ['O' => 'Table', 'Scope' => 'Column']);
        $pdf->endStructContainer();
        $pdf->endStructContainer();

        self::assertMatchesRegularExpression('@/S /TH .*?/A << /O /Table /Scope /Column >> >>@', $pdf->toBytes());
    }

    #[Test]
    public function a_container_writes_its_attribute_object_with_numbers(): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $pdf->enableTagged();
        $page = $pdf->addPage();
        $pdf->beginStructContainer('TD', $page, ['O' => 'Table', 'ColSpan' => 2, 'RowSpan' => 1]);
        $pdf->addStructElement('P', $page->nextMcid(), $page);
        $pdf->endStructContainer();

        self::assertStringContainsString('/A << /O /Table /ColSpan 2 /RowSpan 1 >>', $pdf->toBytes());
    }

    #[Test]
    public function no_attributes_write_no_attribute_object(): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $pdf->enableTagged();
        $page = $pdf->addPage();
        $pdf->addStructElement('P', $page->nextMcid(), $page);

        self::assertStringNotContainsString('/A <<', $pdf->toBytes());
    }

    #[Test]
    public function an_attribute_object_needs_an_owner(): void
    {
        $pdf = PdfDocument::new();
        $page = $pdf->addPage();

        $this->expectException(\InvalidArgumentException::class);
        $pdf->addStructElement('TH', 0, $page, attributes: ['Scope' => 'Column']);
    }

    #[Test]
    public function a_value_that_is_not_a_name_is_rejected(): void
    {
        $pdf = PdfDocument::new();
        $page = $pdf->addPage();

        $this->expectException(\InvalidArgumentException::class);
        $pdf->addStructElement('TH', 0, $page, attributes: ['O' => 'Table', 'Scope' => 'Column >> /K 99']);
    }

    #[Test]
    public function lists_text_strings_and_booleans_take_their_pdf_types(): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $pdf->enableTagged();
        $page = $pdf->addPage();
        $pdf->beginStructContainer('Table', $page, ['O' => 'Table', 'Summary' => 'Sales (Q3) by region']);
        $pdf->addStructElement('TD', $page->nextMcid(), $page, attributes: ['O' => 'Table', 'Headers' => ['h1', 'h2']]);
        $pdf->addStructElement('Figure', $page->nextMcid(), $page, attributes: ['O' => 'Layout', 'BBox' => [10, 20.5, 110, 80], 'BorderColor' => [0, 0.5, 1]]);
        $pdf->addStructElement('P', $page->nextMcid(), $page, attributes: ['O' => 'PrintField', 'Role' => 'cb', 'Checked' => true]);
        $pdf->endStructContainer();
        $bytes = $pdf->toBytes();

        self::assertStringContainsString('/A << /O /Table /Summary (Sales \(Q3\) by region) >>', $bytes);
        self::assertStringContainsString('/A << /O /Table /Headers [(h1) (h2)] >>', $bytes);
        self::assertStringContainsString('/A << /O /Layout /BBox [10 20.5 110 80] /BorderColor [0 0.5 1] >>', $bytes);
        self::assertStringContainsString('/A << /O /PrintField /Role /cb /Checked true >>', $bytes);
    }

    #[Test]
    public function several_owners_write_an_array_of_attribute_objects(): void
    {
        $pdf = PdfDocument::new(compressStreams: false);
        $pdf->enableTagged();
        $page = $pdf->addPage();
        $pdf->addStructElement('TH', $page->nextMcid(), $page, attributes: [
            ['O' => 'Table', 'Scope' => 'Row'],
            ['O' => 'Layout', 'TextAlign' => 'Center'],
        ]);

        self::assertStringContainsString('/A [<< /O /Table /Scope /Row >> << /O /Layout /TextAlign /Center >>]', $pdf->toBytes());
    }

    #[Test]
    public function a_value_of_another_type_is_rejected(): void
    {
        $pdf = PdfDocument::new();
        $page = $pdf->addPage();

        $this->expectException(\InvalidArgumentException::class);
        $pdf->addStructElement('P', 0, $page, attributes: ['O' => 'Layout', 'Width' => new \stdClass]);
    }
}
