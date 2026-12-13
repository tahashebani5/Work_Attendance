<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A table (header row + rows) downloaded as CSV, Excel (.xlsx) or PDF. */
class TableExport
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<list<scalar|null>>  $rows
     */
    public static function download(string $format, string $basename, string $title, array $headers, iterable $rows, ?string $subtitle = null): Response
    {
        return match ($format) {
            'xlsx' => self::xlsx($basename.'.xlsx', $headers, $rows),
            'pdf' => self::pdf($basename.'.pdf', $title, $headers, $rows, $subtitle),
            default => self::csv($basename.'.csv', $headers, $rows),
        };
    }

    public static function csv(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Arabic names correctly
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function xlsx(string $filename, array $headers, iterable $rows): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValuesWithStyle($headers, new Style(fontBold: true, backgroundColor: 'EEF2F7')));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
        }
        $writer->close();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public static function pdf(string $filename, string $title, array $headers, iterable $rows, ?string $subtitle = null): Response
    {
        $html = view('admin.reports.pdf-table', compact('title', 'subtitle', 'headers', 'rows'))->render();

        return self::pdfResponse($html, $filename, landscape: count($headers) > 7);
    }

    public static function pdfResponse(string $html, string $filename, bool $landscape = false): Response
    {
        $tmp = storage_path('framework/mpdf');
        File::ensureDirectoryExists($tmp);

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $landscape ? 'A4-L' : 'A4',
            'tempDir' => $tmp,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 12,
        ]);
        $pdf->SetDirectionality(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
        $pdf->WriteHTML($html);

        return response($pdf->Output($filename, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
