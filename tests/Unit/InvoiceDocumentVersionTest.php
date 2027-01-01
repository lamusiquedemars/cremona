<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\PrivateDocument;
use App\Services\InvoiceDocumentManager;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Mockery;
use PHPUnit\Framework\TestCase;

class InvoiceDocumentVersionTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_download_follows_document_versions_without_changing_invoice(): void
    {
        $original = Mockery::mock(PrivateDocument::class)->makePartial();
        $original->forceFill(['id' => 6, 'version_number' => 1]);
        $corrected = Mockery::mock(PrivateDocument::class)->makePartial();
        $corrected->forceFill(['id' => 7, 'version_number' => 2]);

        foreach ([[$original, $corrected], [$corrected, null]] as [$document, $next]) {
            $relation = Mockery::mock(HasMany::class);
            $relation->shouldReceive('where')->times(3)->andReturnSelf();
            $relation->shouldReceive('orderByDesc')->twice()->andReturnSelf();
            $relation->shouldReceive('first')->once()->andReturn($next);
            $document->shouldReceive('subsequentVersions')->once()->andReturn($relation);
        }

        $invoice = new Invoice;
        $invoice->forceFill(['organization_id' => 2, 'pdf_private_document_id' => 6]);
        $invoice->setRelation('pdfPrivateDocument', $original);

        self::assertSame($corrected, (new InvoiceDocumentManager)->downloadablePdf($invoice));
        self::assertSame(6, $invoice->pdf_private_document_id);
    }
}
