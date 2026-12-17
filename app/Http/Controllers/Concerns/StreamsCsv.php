<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Response as ResponseFacade;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait StreamsCsv
{
    /**
     * Streams a CSV using plain fputcsv() — no package needed. Shared by
     * ReportController and MemberImportController so both export/download
     * the exact same way (UTF-8 BOM so Excel doesn't mangle the ₱ sign, etc.).
     *
     * Return type is StreamedResponse (Symfony), not Illuminate\Http\Response
     * — Response::streamDownload() actually returns the former, and they are
     * siblings (not parent/child), so declaring the latter here throws a
     * TypeError at runtime the moment this method returns.
     */
    private function streamCsv(string $filename, array $headers, Collection $rows): StreamedResponse
    {
        return ResponseFacade::streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM so Excel doesn't mangle the ₱ sign or special characters.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, $this->sanitizeCsvLine($headers));

            foreach ($rows as $row) {
                $sanitizedRow = $row instanceof \Illuminate\Support\Arrayable ? $row->toArray() : (is_array($row) ? $row : [$row]);
                fputcsv($handle, $this->sanitizeCsvLine($sanitizedRow));
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Prefix any value that begins with a spreadsheet-formula trigger so exported
     * CSVs remain readable in Excel/Sheets while preventing formula execution.
     */
    private function sanitizeCsvLine(array $values): array
    {
        return array_map(function ($value) {
            $string = $value === null ? '' : (string) $value;
            $trimmed = ltrim($string, " \t\r\n");

            return preg_match('/^[=+\-@]/', $trimmed) ? "'{$string}" : $string;
        }, $values);
    }
}
