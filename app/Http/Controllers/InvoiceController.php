<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InvoiceController extends Controller
{
    public function download(Sale $sale)
    {
        abort_unless(auth()->user()?->canProcessSales(), 403);
        abort_unless($sale->status === 'completed', 404);
        try {
            // Load the sale with all related data
            $sale = $sale->load(['customer', 'warehouse', 'user', 'items.product']);

            // Generate PDF
            $pdf = Pdf::loadView('invoices.print', compact('sale'));

            // Set paper size and orientation
            $pdf->setPaper('A4', 'portrait');

            // Set additional options
            $pdf->setOptions([
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled' => true,
                'defaultFont' => 'Arial'
            ]);

            // Generate filename
            $filename = 'invoice-' . $sale->invoice_number . '.pdf';

            // Return PDF download
            return $pdf->download($filename);
        } catch (\Exception $e) {
            // Log the error
            \Log::error('Invoice download error: ' . $e->getMessage(), [
                'sale_id' => $sale->id ?? 'unknown',
                'user_id' => auth()->id(),
                'error' => $e->getTraceAsString()
            ]);

            // Return error response
            return response()->json([
                'error' => 'Failed to generate invoice: ' . $e->getMessage()
            ], 500);
        }
    }

    public function preview(Sale $sale)
    {
        try {

            // Load the sale with all related data
            $sale = $sale->load(['customer', 'warehouse', 'user', 'items.product']);

            // Return HTML view for preview
            return view('invoices.print', compact('sale'));
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to preview invoice: ' . $e->getMessage()
            ], 500);
        }
    }
}
