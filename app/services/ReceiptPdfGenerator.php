<?php

declare(strict_types=1);

/**
 * Minimalist POS-style PDF 1.4 Receipt Generator (zero external dependencies).
 * Produces a valid, printable, downloadable PDF directly from an immutable receipt snapshot.
 */
class ReceiptPdfGenerator
{
    public static function generate(array $receipt): string
    {
        $snap = $receipt['snapshot'] ?? [];
        $fin = $snap['financials'] ?? [];
        $pay = $snap['payment'] ?? [];
        $items = $snap['items'] ?? [];

        $lines = [];
        $lines[] = '================================================================';
        $lines[] = '                          MEMOLOG                               ';
        $lines[] = '            Delivery, Errand & Transaction Record               ';
        $lines[] = '================================================================';
        $lines[] = strtoupper((string) ($snap['document_title'] ?? 'TRANSACTION RECEIPT'));
        if (!empty($snap['banner_notice'])) {
            $lines[] = '*** ' . self::wrapLine((string) $snap['banner_notice'], 58)[0] . ' ***';
        }
        $lines[] = '----------------------------------------------------------------';
        $lines[] = self::kvLine('Receipt No:', (string) ($snap['receipt_number'] ?? $receipt['receipt_number'] ?? ''));
        $lines[] = self::kvLine('Order Ref:', (string) ($snap['order_code'] ?? $receipt['order_code'] ?? ''));
        $lines[] = self::kvLine('Issued:', !empty($snap['issued_at']) ? date('Y-m-d H:i', strtotime((string) $snap['issued_at'])) : date('Y-m-d H:i'));
        $lines[] = self::kvLine('Status:', (string) ($snap['transaction_status'] ?? $snap['order_status'] ?? ''));
        $lines[] = '----------------------------------------------------------------';
        $lines[] = 'CUSTOMER DETAILS';
        $lines[] = self::kvLine('Display Name:', (string) ($snap['customer_display_name'] ?? ''));
        $lines[] = self::kvLine('Customer Ref:', (string) ($snap['customer_code'] ?? ''));
        if (!empty($snap['customer_contact']) && $snap['customer_contact'] !== 'Not provided') {
            $lines[] = self::kvLine('Contact:', (string) $snap['customer_contact']);
        }
        foreach (self::wrapLine('Address: ' . (string) ($snap['delivery_address'] ?? ''), 64) as $wl) {
            $lines[] = $wl;
        }
        $lines[] = '----------------------------------------------------------------';
        $lines[] = 'RIDER & TIMESTAMPS';
        $lines[] = self::kvLine('Rider:', trim((string) ($snap['rider_name'] ?? '') . ' (' . (string) ($snap['rider_code'] ?? '-') . ')'));
        if (!empty($snap['order_submitted_at'])) {
            $lines[] = self::kvLine('Submitted:', date('Y-m-d H:i', strtotime((string) $snap['order_submitted_at'])));
        }
        foreach ($snap['store_arrivals'] ?? [] as $sa) {
            $lines[] = self::kvLine('Store Arrival:', mb_strimwidth((string) ($sa['store'] ?? 'Store'), 0, 22, '..') . ' @ ' . date('H:i', strtotime((string) $sa['arrived_at'])));
        }
        if (!empty($snap['customer_arrived_at'])) {
            $lines[] = self::kvLine('Dest. Arrival:', date('Y-m-d H:i', strtotime((string) $snap['customer_arrived_at'])));
        }
        if (!empty($snap['delivered_at'])) {
            $lines[] = self::kvLine('Delivered At:', date('Y-m-d H:i', strtotime((string) $snap['delivered_at'])));
        }
        if (!empty($snap['delivery_tracking_code'])) {
            $lines[] = self::kvLine('Delivery Ref:', (string) $snap['delivery_tracking_code']);
        }
        if (!empty($snap['cancellation_reason'])) {
            $lines[] = '----------------------------------------------------------------';
            $lines[] = 'CANCELLATION DETAILS';
            foreach (self::wrapLine('Reason: ' . (string) $snap['cancellation_reason'], 64) as $wl) {
                $lines[] = $wl;
            }
            if (!empty($snap['cancellation_resolution'])) {
                foreach (self::wrapLine('Resolution: ' . (string) $snap['cancellation_resolution'], 64) as $wl) {
                    $lines[] = $wl;
                }
            }
        }
        $lines[] = '----------------------------------------------------------------';
        $lines[] = sprintf('%-32s %6s %10s %13s', 'ITEM / STORE', 'QTY', 'UNIT', 'TOTAL');
        $lines[] = '----------------------------------------------------------------';
        if (empty($items)) {
            $lines[] = '(No itemized purchases recorded)';
        } else {
            foreach ($items as $it) {
                $desc = (string) ($it['description'] ?? 'Item');
                $est = (string) ($it['establishment'] ?? '');
                $qtyStr = $it['quantity'] !== null ? rtrim(rtrim(number_format((float) $it['quantity'], 2, '.', ''), '0'), '.') : '-';
                $uStr = $it['unit_price'] !== null ? 'P' . number_format((float) $it['unit_price'], 2) : 'TBC';
                $tStr = $it['line_total'] !== null ? 'P' . number_format((float) $it['line_total'], 2) : 'To Confirm';
                $lines[] = sprintf('%-32s %6s %10s %13s', mb_strimwidth($desc, 0, 32, '..'), $qtyStr, $uStr, $tStr);
                if ($est !== '') {
                    $lines[] = '  @ ' . mb_strimwidth($est, 0, 58, '..');
                }
            }
        }
        $lines[] = '----------------------------------------------------------------';
        $prefix = !empty($fin['is_estimate']) ? 'Est. ' : '';
        $hasUnknown = !empty($fin['has_unknown_prices']) || ($fin['subtotal'] ?? null) === null;
        if ($hasUnknown && ($fin['subtotal'] ?? null) === null) {
            $lines[] = sprintf('%-42s %21s', $prefix . 'Purchase Subtotal', 'Price to be confirmed');
        } else {
            $lines[] = self::moneyLine($prefix . 'Purchase Subtotal', (float) ($fin['subtotal'] ?? 0));
            if ($hasUnknown) {
                $lines[] = '  (+ unpriced items: Price to be confirmed)';
            }
        }
        $lines[] = self::moneyLine($prefix . 'Delivery Fee', (float) ($fin['delivery_fee'] ?? 0));
        if ((float) ($fin['additional_charges'] ?? 0) > 0) {
            $lines[] = self::moneyLine($prefix . 'Additional Charges', (float) $fin['additional_charges']);
        }
        if ((float) ($fin['discount'] ?? 0) > 0) {
            $lines[] = self::moneyLine('Discount', -1.0 * (float) $fin['discount']);
        }
        if ((float) ($fin['tax_rate'] ?? 0) > 0) {
            if (!$hasUnknown) {
                $lines[] = self::moneyLine('Taxable Amount', (float) ($fin['taxable_amount'] ?? 0));
            }
            $taxLbl = (string) ($fin['tax_label'] ?? 'Tax') . ' (' . number_format((float) $fin['tax_rate'], 2) . '%)';
            if ($hasUnknown) {
                $lines[] = sprintf('%-42s %21s', $taxLbl, 'To be confirmed');
            } else {
                $lines[] = self::moneyLine($taxLbl, (float) ($fin['tax_amount'] ?? 0));
            }
        }
        $lines[] = '================================================================';
        if ($hasUnknown) {
            $lines[] = sprintf('%-36s %27s', strtoupper($prefix . 'TOTAL'), 'P' . number_format((float) ($fin['grand_total'] ?? 0), 2) . ' + Items TBC');
        } else {
            $lines[] = self::moneyLine(strtoupper($prefix . 'GRAND TOTAL'), (float) ($fin['grand_total'] ?? 0));
        }
        $lines[] = '================================================================';
        $lines[] = 'PAYMENT DETAILS';
        $lines[] = self::kvLine('Mode:', (string) ($pay['method_label'] ?? 'Cash on Delivery'));
        $lines[] = self::kvLine('Payment Status:', (string) ($pay['status'] ?? 'Pending'));
        if (($pay['method'] ?? '') === 'cash_on_delivery' && $pay['cash_received'] !== null) {
            $lines[] = self::moneyLine('Cash Received', (float) $pay['cash_received']);
            $lines[] = self::moneyLine('Change', (float) ($pay['change_given'] ?? 0));
        } elseif ((float) ($pay['amount_paid'] ?? 0) > 0) {
            $lines[] = self::moneyLine('Amount Paid', (float) $pay['amount_paid']);
        }
        if ((float) ($pay['balance_due'] ?? 0) > 0) {
            $lines[] = self::moneyLine('Remaining Balance', (float) $pay['balance_due']);
        }
        if ((float) ($pay['refund_amount'] ?? 0) > 0) {
            $lines[] = self::moneyLine('Refund Amount', (float) $pay['refund_amount']);
        }
        if (!empty($pay['reference'])) {
            $lines[] = self::kvLine('Payment Ref:', (string) $pay['reference']);
        }
        $lines[] = '----------------------------------------------------------------';
        $lines[] = self::kvLine('Verification ID:', (string) ($snap['verification_code'] ?? ''));
        if (!empty($receipt['confirmed_at'])) {
            $lines[] = self::kvLine('Confirmed By:', trim((string) ($receipt['confirmed_by_name'] ?? 'Authorized') . ' @ ' . date('Y-m-d H:i', strtotime((string) $receipt['confirmed_at']))));
        }
        $lines[] = '';
        foreach (self::wrapLine((string) ($snap['disclaimer'] ?? ''), 64) as $wl) {
            $lines[] = $wl;
        }
        if (!empty($snap['thank_you_note'])) {
            $lines[] = '';
            $lines[] = (string) $snap['thank_you_note'];
        }

        return self::renderMonospacePdf($lines);
    }

    private static function kvLine(string $k, string $v): string
    {
        return sprintf('%-18s %s', $k, mb_strimwidth($v, 0, 45, '..'));
    }

    private static function moneyLine(string $label, float $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        $val = $sign . 'P' . number_format(abs($amount), 2);
        return sprintf('%-46s %17s', $label, $val);
    }

    private static function wrapLine(string $text, int $width): array
    {
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? $text;
        return explode("\n", wordwrap(trim($clean), $width, "\n", true));
    }

    private static function escapePdfText(string $text): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? $text;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }

    /**
     * Build a clean multi-page capable PDF 1.4 document using built-in Courier font.
     */
    private static function renderMonospacePdf(array $lines): string
    {
        $pageHeight = 842; // A4 portrait points
        $pageWidth = 595;
        $marginX = 48;
        $startY = 790;
        $lineH = 12.5;
        $maxLinesPerPage = 58;

        $chunks = array_chunk($lines, $maxLinesPerPage);
        if (empty($chunks)) {
            $chunks = [['MEMOLOG Receipt']];
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = ''; // Placeholder for /Pages
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';

        $pageObjIds = [];
        $nextId = 4;

        foreach ($chunks as $chunk) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjIds[] = $pageId;

            $stream = "BT\n/F1 9.5 Tf\n";
            $y = $startY;
            foreach ($chunk as $line) {
                $escaped = self::escapePdfText((string) $line);
                $stream .= sprintf("1 0 0 1 %d %.1f Tm (%s) Tj\n", $marginX, $y, $escaped);
                $y -= $lineH;
            }
            $stream .= "ET\n";

            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageWidth} {$pageHeight}] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>";
        }

        $kidsStr = implode(' ', array_map(fn(int $id): string => "{$id} 0 R", $pageObjIds));
        $objects[2] = "<< /Type /Pages /Kids [{$kidsStr}] /Count " . count($pageObjIds) . " >>";

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
        return $pdf;
    }
}
