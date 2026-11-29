<?php

namespace App\Http\Controllers;

use App\Models\CatalogTransfer;
use App\Models\Product;
use App\Services\Catalog\ProductExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CatalogTransferDownloadController extends Controller
{
    public function download(Request $request, CatalogTransfer $transfer, string $kind = 'result'): BinaryFileResponse
    {
        Gate::authorize('download', $transfer);

        $relativePath = match ($kind) {
            'errors' => $transfer->error_report_path,
            default => $transfer->result_path,
        };

        abort_if($relativePath === null || $relativePath === '', 404, 'File transfer tidak tersedia.');

        $disk = Storage::disk($transfer->source_disk);
        abort_unless($disk->exists($relativePath), 404, 'File sudah kedaluwarsa atau telah dihapus.');

        $downloadName = $kind === 'errors'
            ? "karima-import-errors-{$transfer->ulid}.xlsx"
            : "karima-products-{$transfer->ulid}.".($transfer->format === 'csv' ? 'csv' : 'xlsx');

        return response()->download($disk->path($relativePath), $downloadName);
    }

    public function template(ProductExportService $exportService): BinaryFileResponse
    {
        abort_unless(
            Gate::allows('import', Product::class) || Gate::allows('export', Product::class),
            403,
        );

        $tmpPath = sys_get_temp_dir().'/karima-product-template-'.uniqid('', true).'.xlsx';
        $exportService->exportTemplateToPath($tmpPath);

        return response()
            ->download($tmpPath, 'karima-product-import-template.xlsx')
            ->deleteFileAfterSend(true);
    }
}
