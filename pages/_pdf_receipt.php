<?php
/**
 * PistonPro — Pure-PHP Zero-Dependency PDF 1.4 Electronic Receipt Generator
 * Generates tamper-proof A4 PDF receipts under /assets/resources/uploads/receipts/
 */

function pdf_escape_text(string $text): string
{
    // Normalize non-ASCII punctuation to crisp PDF WinAnsi/ASCII equivalents
    $text = str_replace(
        ['—', '–', '•', '“', '”', '’', '→', '←', '×'],
        ['-', '-', '*', '"', '"', "'", '->', '<-', 'x'],
        $text
    );
    $text = preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function pdf_wrap_text(string $text, int $maxChars): array
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if ($clean === '') {
        return [''];
    }
    return explode("\n", wordwrap($clean, $maxChars, "\n", true));
}

function build_simple_pdf(array $pagesStreams): string
{
    $objects = [];

    // 1: Catalog
    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

    // 3: Helvetica Regular, 4: Helvetica Bold
    $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

    $pageObjIds = [];
    $nextId     = 5;

    foreach ($pagesStreams as $stream) {
        $contentId = $nextId++;
        $pageId    = $nextId++;
        $len       = strlen($stream);

        $objects[$contentId] = "<< /Length {$len} >>\nstream\n{$stream}\nendstream";
        $objects[$pageId]    = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentId} 0 R >>";
        $pageObjIds[]        = $pageId;
    }

    $kidsRefs   = implode(' ', array_map(fn($id) => "{$id} 0 R", $pageObjIds));
    $pageCount  = count($pageObjIds);
    $objects[2] = "<< /Type /Pages /Kids [ {$kidsRefs} ] /Count {$pageCount} >>";

    ksort($objects);

    $pdf     = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $totalObjs  = count($objects) + 1;
    $pdf .= "xref\n0 {$totalObjs}\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i < $totalObjs; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    }

    $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
    return $pdf;
}

/**
 * Compile an itemized Official PDF Receipt for a Paid invoice, write it to disk,
 * store its URL in invoice.PdfReceiptUrl, and return ['url' => ..., 'path' => ...].
 */
function generate_invoice_pdf_receipt(PDO $db, string $invoiceId): array
{
    $stmt = $db->prepare("
        SELECT inv.*,
               w.LicensePlate, w.CustomerName, w.CustomerEmail, w.CustomerPhone,
               w.ServiceScope, w.IntakeMileage,
               v.Make, v.Model, v.Year, v.VIN
        FROM `invoice` inv
        JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
        LEFT JOIN `vehicle` v ON w.VehicleID = v.VehicleID
        WHERE inv.InvoiceID = ?
    ");
    $stmt->execute([$invoiceId]);
    $inv = $stmt->fetch();

    if (!$inv) {
        throw new RuntimeException("Invoice {$invoiceId} not found.");
    }

    $linesStmt = $db->prepare("
        SELECT * FROM `invoice_line_item`
        WHERE InvoiceID = ? AND IsVoided = 0
        ORDER BY FIELD(ItemType, 'Part', 'Labor', 'Fee', 'Discount'), LineItemID ASC
    ");
    $linesStmt->execute([$invoiceId]);
    $lines = $linesStmt->fetchAll();

    $stream = '';

    $addText = function (float $x, float $y, string $text, string $font = 'F1', float $size = 10, array $rgb = [0.1, 0.1, 0.1]) use (&$stream): void {
        $safe = pdf_escape_text($text);
        $r = number_format($rgb[0], 3, '.', '');
        $g = number_format($rgb[1], 3, '.', '');
        $b = number_format($rgb[2], 3, '.', '');
        $stream .= "BT /{$font} {$size} Tf {$r} {$g} {$b} rg {$x} {$y} Td ({$safe}) Tj ET\n";
    };

    $addRect = function (float $x, float $y, float $w, float $h, array $rgb) use (&$stream): void {
        $r = number_format($rgb[0], 3, '.', '');
        $g = number_format($rgb[1], 3, '.', '');
        $b = number_format($rgb[2], 3, '.', '');
        $stream .= "{$r} {$g} {$b} rg {$x} {$y} {$w} {$h} re f\n";
    };

    $addLine = function (float $x1, float $y1, float $x2, float $y2, float $width = 0.6, array $rgb = [0.8, 0.8, 0.8]) use (&$stream): void {
        $r = number_format($rgb[0], 3, '.', '');
        $g = number_format($rgb[1], 3, '.', '');
        $b = number_format($rgb[2], 3, '.', '');
        $stream .= "{$width} w {$r} {$g} {$b} RG {$x1} {$y1} m {$x2} {$y2} l S\n";
    };

    // Dark Header Banner with Gold Accent Bar
    $addRect(0, 756, 595, 86, [0.04, 0.04, 0.04]);
    $addRect(0, 752, 595, 4, [1.0, 0.74, 0.05]);
    $addText(40, 804, 'PISTONPRO WORKSHOP', 'F2', 20, [1.0, 0.74, 0.05]);
    $addText(40, 784, 'Vehicle Service Tracking & Diagnostic Center', 'F1', 9.5, [0.82, 0.82, 0.82]);
    $addText(40, 769, 'Official Electronic Tax Invoice & Payment Receipt', 'F1', 9, [0.65, 0.65, 0.65]);

    $addText(405, 806, 'OFFICIAL RECEIPT', 'F2', 14, [1.0, 1.0, 1.0]);
    $addText(405, 788, 'Invoice ID: ' . $inv->InvoiceID, 'F2', 10, [1.0, 0.85, 0.15]);
    $addText(405, 773, 'Status: ' . strtoupper($inv->PaymentStatus), 'F2', 9.5, [0.25, 0.82, 0.45]);

    // Customer & Vehicle Metadata Box
    $y = 724;
    $addText(40, $y, 'BILLED TO', 'F2', 8.5, [0.45, 0.45, 0.45]);
    $addText(315, $y, 'VEHICLE & WORK ORDER', 'F2', 8.5, [0.45, 0.45, 0.45]);

    $y -= 15;
    $addText(40, $y, (string) $inv->CustomerName, 'F2', 11, [0.08, 0.08, 0.08]);
    $vehLabel = $inv->Make ? "{$inv->Make} {$inv->Model} ({$inv->Year})" : 'Walk-In Vehicle';
    $addText(315, $y, "{$inv->LicensePlate} - {$vehLabel}", 'F2', 11, [0.08, 0.08, 0.08]);

    $y -= 14;
    $addText(40, $y, 'Email: ' . $inv->CustomerEmail, 'F1', 9.5, [0.25, 0.25, 0.25]);
    $addText(315, $y, 'Work Order: ' . $inv->WorkOrderID . '  |  Odometer: ' . number_format((int) $inv->IntakeMileage) . ' km', 'F1', 9.5, [0.25, 0.25, 0.25]);

    $y -= 14;
    $addText(40, $y, 'Phone: ' . $inv->CustomerPhone, 'F1', 9.5, [0.25, 0.25, 0.25]);
    $addText(315, $y, 'Issued: ' . $inv->IssuedAt, 'F1', 9.5, [0.25, 0.25, 0.25]);

    $y -= 14;
    $pmText = 'Payment Method: ' . ($inv->PaymentMethod ?: 'N/A');
    if (strlen($pmText) > 52) {
        $pmText = substr($pmText, 0, 49) . '...';
    }
    $addText(40, $y, $pmText, 'F1', 9.0, [0.25, 0.25, 0.25]);
    $addText(315, $y, 'Settled At: ' . ($inv->SettledAt ?: 'Pending'), 'F1', 9.0, [0.25, 0.25, 0.25]);

    if (!empty($inv->PaymentRef)) {
        $y -= 14;
        $addText(40, $y, 'Settlement Ref: ' . $inv->PaymentRef, 'F1', 9.5, [0.25, 0.25, 0.25]);
    }

    // Table Header
    $y -= 26;
    $addRect(40, $y - 6, 515, 22, [0.1, 0.1, 0.1]);
    $addText(48, $y + 1, 'TYPE', 'F2', 8.5, [1.0, 0.85, 0.15]);
    $addText(105, $y + 1, 'DESCRIPTION', 'F2', 8.5, [1.0, 0.85, 0.15]);
    $addText(365, $y + 1, 'QTY', 'F2', 8.5, [1.0, 0.85, 0.15]);
    $addText(415, $y + 1, 'UNIT (RM)', 'F2', 8.5, [1.0, 0.85, 0.15]);
    $addText(488, $y + 1, 'TOTAL (RM)', 'F2', 8.5, [1.0, 0.85, 0.15]);

    $y -= 22;
    foreach ($lines as $ln) {
        if ($y < 175) {
            break; // Prevent overflow on single-page receipt
        }
        $descLines = pdf_wrap_text((string) $ln->Description, 44);
        $sign      = $ln->ItemType === 'Discount' ? '-' : '';
        $qtyStr    = $ln->ItemType === 'Labor'
            ? number_format((float) $ln->Quantity, 2, '.', '') . ' hrs'
            : rtrim(rtrim(number_format((float) $ln->Quantity, 2, '.', ''), '0'), '.');

        $addText(48, $y, strtoupper((string) $ln->ItemType), 'F2', 8.5, [0.25, 0.25, 0.25]);
        $addText(105, $y, $descLines[0], 'F1', 9, [0.1, 0.1, 0.1]);
        $addText(365, $y, $qtyStr, 'F1', 9, [0.15, 0.15, 0.15]);
        $addText(415, $y, number_format((float) $ln->UnitPrice, 2), 'F1', 9, [0.15, 0.15, 0.15]);
        $addText(488, $y, $sign . number_format(abs((float) $ln->LineTotal), 2), 'F2', 9, [0.08, 0.08, 0.08]);

        if (isset($descLines[1])) {
            $y -= 12;
            $addText(105, $y, $descLines[1], 'F1', 8.5, [0.3, 0.3, 0.3]);
        }

        $y -= 8;
        $addLine(40, $y, 555, $y, 0.4, [0.88, 0.88, 0.88]);
        $y -= 14;
    }

    // Totals Box
    $y -= 8;
    $addLine(340, $y + 12, 555, $y + 12, 1.0, [0.2, 0.2, 0.2]);

    $addText(345, $y - 4, 'Parts Subtotal:', 'F1', 9.5, [0.25, 0.25, 0.25]);
    $addText(478, $y - 4, 'RM ' . number_format((float) $inv->SubtotalParts, 2), 'F1', 9.5, [0.1, 0.1, 0.1]);

    $y -= 16;
    $addText(345, $y - 4, 'Labor Subtotal:', 'F1', 9.5, [0.25, 0.25, 0.25]);
    $addText(478, $y - 4, 'RM ' . number_format((float) $inv->SubtotalLabor, 2), 'F1', 9.5, [0.1, 0.1, 0.1]);

    if (abs((float) $inv->SubtotalOther) > 0.001) {
        $y -= 16;
        $addText(345, $y - 4, 'Fees / Discounts:', 'F1', 9.5, [0.25, 0.25, 0.25]);
        $addText(478, $y - 4, 'RM ' . number_format((float) $inv->SubtotalOther, 2), 'F1', 9.5, [0.1, 0.1, 0.1]);
    }

    $y -= 16;
    $addText(345, $y - 4, 'SST (' . number_format((float) $inv->TaxRate, 0) . '%):', 'F1', 9.5, [0.25, 0.25, 0.25]);
    $addText(478, $y - 4, 'RM ' . number_format((float) $inv->TaxAmount, 2), 'F1', 9.5, [0.1, 0.1, 0.1]);

    $y -= 26;
    $addRect(338, $y - 8, 217, 26, [0.06, 0.06, 0.06]);
    $addText(348, $y, 'GRAND TOTAL:', 'F2', 11, [1.0, 0.85, 0.15]);
    $addText(466, $y, 'RM ' . number_format((float) $inv->GrandTotal, 2), 'F2', 11.5, [1.0, 1.0, 1.0]);

    // Footer Verification Notice
    $addLine(40, 74, 555, 74, 0.6, [0.8, 0.8, 0.8]);
    $addText(40, 58, 'Thank you for trusting PistonPro Workshop. This is a computer-generated electronic receipt and requires no physical signature.', 'F1', 8.5, [0.4, 0.4, 0.4]);
    $addText(40, 44, 'Document Hash: ' . strtoupper(substr(hash('sha256', $inv->InvoiceID . '|' . $inv->GrandTotal . '|' . ($inv->SettledAt ?? '')), 0, 20)) . '   |   Generated: ' . date('Y-m-d H:i:s'), 'F1', 8, [0.5, 0.5, 0.5]);

    $pdfBinary = build_simple_pdf([$stream]);

    $dir = dirname(__DIR__) . '/assets/resources/uploads/receipts';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $filename   = 'PistonPro_Receipt_' . $inv->InvoiceID . '.pdf';
    $fullPath   = $dir . '/' . $filename;
    $publicPath = '/assets/resources/uploads/receipts/' . $filename;

    file_put_contents($fullPath, $pdfBinary);

    $db->prepare("UPDATE `invoice` SET PdfReceiptUrl = ? WHERE InvoiceID = ?")
        ->execute([$publicPath, $invoiceId]);

    return [
        'url'      => $publicPath,
        'path'     => $fullPath,
        'filename' => $filename,
    ];
}
