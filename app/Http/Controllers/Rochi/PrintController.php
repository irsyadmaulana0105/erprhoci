<?php

namespace App\Http\Controllers\Rochi;

use App\Http\Controllers\Controller;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\Letter;
use App\Services\Rochi\LetterEditor;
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

    public function update(Request $request, LetterEditor $editor, string $type, int $id): JsonResponse
    {
        $letter = $this->letter($type, $id);

        abort_unless($letter->canBeEdited(), 403, 'Surat ini sudah dikirim, jadi isinya tidak bisa diubah lagi.');
        abort_unless(hash_equals($letter->hash(), (string) $request->input('hash')), 409, 'Isi surat sudah diubah orang lain. Muat ulang halaman ini lalu ulangi perubahannya.');

        $data = $request->validate([
            'changes' => ['present', 'array', 'max:1000'],
            'changes.*.key' => ['required', 'string', 'max:60'],
            'changes.*.value' => ['present', 'nullable', 'string', 'max:3000'],
            'rows' => ['nullable', 'array', 'max:200'],
            'rows.*' => ['required', 'string', 'distinct:strict', 'regex:/^n?\d{1,4}$/'],
        ]);

        $editor->apply($letter, array_column($data['changes'], 'value', 'key'), $data['rows'] ?? null);

        return response()->json(['url' => $letter->printUrl()]);
    }

    private function show(Request $request, string $type, int $id): View
    {
        $letter = $this->letter($type, $id);
        $letter->isEditing = $request->boolean('ubah') && $letter->canBeEdited();

        return view("rochi.print.{$type}", [
            'letter' => $letter,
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
