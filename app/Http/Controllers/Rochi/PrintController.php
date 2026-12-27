<?php

namespace App\Http\Controllers\Rochi;

use App\Http\Controllers\Controller;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\Letter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrintController extends Controller
{
    public function quotation(Request $request, int $id): View
    {
        return $this->show($request, 'penawaran', $id);
    }

    public function purchaseOrder(Request $request, int $id): View
    {
        return $this->show($request, 'po', $id);
    }

    public function deliveryNote(Request $request, int $id): View
    {
        return $this->show($request, 'surat-jalan', $id);
    }

    public function markAsChecked(Request $request, string $type, int $id): JsonResponse
    {
        $letter = $this->letter($type, $id);

        // Surat bisa diubah orang lain selagi halaman ini terbuka.
        abort_if($letter->missing() || ! hash_equals($letter->hash(), (string) $request->input('hash')), 409, 'Isi surat sudah berubah. Muat ulang halaman ini lalu periksa lagi.');

        $letter->markAsChecked();

        return response()->json(['checked' => true]);
    }

    private function show(Request $request, string $type, int $id): View
    {
        return view("rochi.print.{$type}", [
            'letter' => $this->letter($type, $id),
            'isPreview' => $request->boolean('pratinjau'),
        ]);
    }

    private function letter(string $type, int $id): Letter
    {
        return match ($type) {
            'penawaran' => Letter::quotation(Estimate::findOrFail($id)),
            'po' => Letter::purchaseOrder(PurchaseOrder::findOrFail($id)),
            'surat-jalan' => Letter::deliveryNote(DeliveryNote::findOrFail($id)),
        };
    }
}
