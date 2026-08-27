<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\InvoiceRepository;
use FPDF;

/**
 * Renders a downloadable PDF invoice with FPDF.
 *
 * Layout is intentionally plain and print-safe: no external assets, no fonts to
 * install, works on shared hosting. Every string is passed through latin1() so
 * FPDF's core fonts never emit mojibake for names with accents.
 */
final class InvoicePdfService
{
    private InvoiceRepository $invoices;

    public function __construct(?InvoiceRepository $invoices = null)
    {
        $this->invoices = $invoices ?? new InvoiceRepository();
    }

    /**
     * @return array{filename:string,content:string}|null
     */
    public function render(int $invoiceId): ?array
    {
        $invoice = $this->invoices->findDetailed($invoiceId);
        if ($invoice === null) {
            return null;
        }
        $items    = $this->invoices->items($invoiceId);
        $payments = $this->invoices->payments($invoiceId);

        $currency  = (string) $invoice['currency'];
        $brand     = (string) SettingService::get('branding.site_name', 'HostFlow');
        $company   = (string) SettingService::get('branding.company_name', $brand);
        $address   = (string) SettingService::get('branding.company_address', '');
        $taxId     = (string) SettingService::get('branding.company_tax_id', '');
        $support   = (string) SettingService::get('branding.support_email', '');

        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetTitle('Invoice ' . (string) $invoice['invoice_number']);
        $pdf->SetAuthor($company);
        $pdf->SetCreator('HostFlow');
        $pdf->SetAutoPageBreak(true, 22);
        $pdf->AddPage();

        // ---- header ---------------------------------------------------------
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->SetTextColor(30, 27, 75);
        $pdf->Cell(120, 10, $this->latin1($company), 0, 0, 'L');

        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(0, 10, 'INVOICE', 0, 1, 'R');

        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(100, 116, 139);
        $startY = $pdf->GetY();
        $pdf->MultiCell(110, 4.4, $this->latin1($address), 0, 'L');
        if ($taxId !== '') {
            $pdf->MultiCell(110, 4.4, $this->latin1('Tax ID: ' . $taxId), 0, 'L');
        }
        if ($support !== '') {
            $pdf->MultiCell(110, 4.4, $this->latin1($support), 0, 'L');
        }
        $leftBottom = $pdf->GetY();

        // Invoice meta block, right aligned.
        $pdf->SetXY(130, $startY);
        $pdf->SetFont('Helvetica', '', 9);
        foreach ([
            'Invoice number' => (string) $invoice['invoice_number'],
            'Issue date'     => format_date((string) $invoice['issue_date']),
            'Due date'       => format_date((string) $invoice['due_date']),
            'Status'         => human_status((string) $invoice['status']),
        ] as $label => $value) {
            $pdf->SetX(130);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->Cell(32, 5, $this->latin1($label), 0, 0, 'L');
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Cell(0, 5, $this->latin1($value), 0, 1, 'R');
        }

        $pdf->SetY(max($leftBottom, $pdf->GetY()) + 6);

        // ---- bill to --------------------------------------------------------
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(0, 6, 'Billed to', 0, 1);

        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->SetTextColor(51, 65, 85);
        $customerLines = array_values(array_filter([
            trim(((string) $invoice['first_name']) . ' ' . ((string) $invoice['last_name'])),
            (string) ($invoice['company'] ?? ''),
            (string) ($invoice['address1'] ?? ''),
            (string) ($invoice['address2'] ?? ''),
            trim(implode(', ', array_filter([
                (string) ($invoice['city'] ?? ''),
                (string) ($invoice['state'] ?? ''),
                (string) ($invoice['postcode'] ?? ''),
            ]))),
            (string) ($invoice['country'] ?? ''),
            (string) $invoice['email'],
        ], static fn (string $line): bool => trim($line) !== ''));

        foreach ($customerLines as $line) {
            $pdf->Cell(0, 4.8, $this->latin1($line), 0, 1);
        }

        $pdf->Ln(4);

        // ---- items table ----------------------------------------------------
        $pdf->SetFillColor(241, 245, 249);
        $pdf->SetTextColor(51, 65, 85);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(96, 8, ' Description', 0, 0, 'L', true);
        $pdf->Cell(16, 8, 'Qty', 0, 0, 'C', true);
        $pdf->Cell(30, 8, 'Amount', 0, 0, 'R', true);
        $pdf->Cell(28, 8, 'Total ', 0, 1, 'R', true);

        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(15, 23, 42);

        foreach ($items as $item) {
            $description = (string) $item['description'];
            $period      = '';
            if (!empty($item['period_start']) && !empty($item['period_end'])) {
                $period = sprintf(
                    'Period: %s to %s',
                    format_date((string) $item['period_start']),
                    format_date((string) $item['period_end'])
                );
            }

            $y = $pdf->GetY();
            $pdf->MultiCell(96, 5, $this->latin1(' ' . $description), 0, 'L');
            $rowHeight = $pdf->GetY() - $y;

            if ($period !== '') {
                $pdf->SetFont('Helvetica', 'I', 7.5);
                $pdf->SetTextColor(100, 116, 139);
                $pdf->MultiCell(96, 4, $this->latin1(' ' . $period), 0, 'L');
                $rowHeight = $pdf->GetY() - $y;
                $pdf->SetFont('Helvetica', '', 9);
                $pdf->SetTextColor(15, 23, 42);
            }

            $pdf->SetXY(106, $y);
            $pdf->Cell(16, $rowHeight, (string) (int) $item['quantity'], 0, 0, 'C');
            $pdf->Cell(30, $rowHeight, $this->latin1($this->amount((float) $item['unit_amount'], $currency)), 0, 0, 'R');
            $pdf->Cell(28, $rowHeight, $this->latin1($this->amount((float) $item['total'], $currency) . ' '), 0, 1, 'R');

            $pdf->SetDrawColor(226, 232, 240);
            $pdf->Line(10, $pdf->GetY(), 200, $pdf->GetY());
            $pdf->Ln(1.5);
        }

        // ---- totals ---------------------------------------------------------
        $pdf->Ln(2);
        $rows = [
            ['Subtotal', (float) $invoice['subtotal']],
        ];
        if ((float) $invoice['discount'] > 0) {
            $rows[] = ['Discount', -1 * (float) $invoice['discount']];
        }
        if ((float) $invoice['tax'] > 0) {
            $rows[] = ['Tax', (float) $invoice['tax']];
        }
        $rows[] = ['Total', (float) $invoice['total']];
        if ((float) $invoice['paid_amount'] > 0) {
            $rows[] = ['Paid', (float) $invoice['paid_amount']];
        }
        $rows[] = ['Balance due', (float) $invoice['balance']];

        foreach ($rows as $index => [$label, $value]) {
            $isTotal = in_array($label, ['Total', 'Balance due'], true);
            $pdf->SetX(120);
            $pdf->SetFont('Helvetica', $isTotal ? 'B' : '', $isTotal ? 10 : 9);
            $pdf->SetTextColor($isTotal ? 15 : 100, $isTotal ? 23 : 116, $isTotal ? 42 : 139);
            $pdf->Cell(45, 6, $this->latin1($label), 0, 0, 'R');
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Cell(35, 6, $this->latin1($this->amount($value, $currency) . ' '), 0, 1, 'R');
        }

        // ---- payments -------------------------------------------------------
        if ($payments !== []) {
            $pdf->Ln(6);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Cell(0, 6, 'Payments received', 0, 1);
            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->SetTextColor(71, 85, 105);

            foreach ($payments as $payment) {
                if ((string) $payment['status'] === 'failed') {
                    continue;
                }
                $pdf->Cell(0, 4.8, $this->latin1(sprintf(
                    '%s  -  %s via %s  (ref %s)',
                    format_date((string) ($payment['paid_at'] ?? $payment['created_at'])),
                    $this->amount((float) $payment['amount'], $currency),
                    ucfirst((string) $payment['gateway']),
                    (string) $payment['transaction_id']
                )), 0, 1);
            }
        }

        // ---- notes / footer -------------------------------------------------
        $notes = trim((string) ($invoice['notes'] ?? ''));
        if ($notes !== '') {
            $pdf->Ln(6);
            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->MultiCell(0, 4.4, $this->latin1($notes), 0, 'L');
        }

        $pdf->SetY(-18);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell(0, 4, $this->latin1(sprintf(
            '%s  |  Invoice %s  |  Generated %s UTC',
            $company,
            (string) $invoice['invoice_number'],
            gmdate('Y-m-d H:i')
        )), 0, 1, 'C');

        $content = (string) $pdf->Output('S');

        return [
            'filename' => 'invoice-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $invoice['invoice_number']) . '.pdf',
            'content'  => $content,
        ];
    }

    /**
     * FPDF core fonts are latin1 only; the currency code is used instead of a
     * symbol so INR/AED render correctly rather than as a blank glyph.
     */
    private function amount(float $value, string $currency): string
    {
        return $currency . ' ' . number_format($value, 2);
    }

    private function latin1(string $text): string
    {
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);

        return $converted === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text : $converted;
    }
}
