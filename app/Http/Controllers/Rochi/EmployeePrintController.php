<?php

namespace App\Http\Controllers\Rochi;

use App\Enums\Rochi\CashType;
use App\Enums\Rochi\PortalApp;
use App\Http\Controllers\Controller;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\WorkCertificate;
use App\Models\User;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\Letter;
use Illuminate\Contracts\View\View;
use NumberFormatter;

class EmployeePrintController extends Controller
{
    public function certificate(int $id): View
    {
        $certificate = WorkCertificate::with('company.profile.address')->findOrFail($id);
        $user = auth()->user();

        abort_unless($user->ownsCompany($certificate->company) || ($certificate->user_id === $user->id && AppAccess::allows(PortalApp::Attendance)), 403);

        return view('rochi.print.surat-keterangan', ['certificate' => $certificate, 'company' => $certificate->company, 'city' => Letter::city($certificate->company->profile?->address?->city)]);
    }

    public function receipt(int $id): View
    {
        $entry = CashEntry::with('company.profile.address')->findOrFail($id);

        abort_unless($entry->requested_by === auth()->id() || AppAccess::allows(PortalApp::Cash), 403);
        abort_unless($entry->is_paid && $entry->type === CashType::Reimbursement, 404);

        return view('rochi.print.kwitansi', [
            'entry' => $entry,
            'company' => $entry->company,
            'city' => Letter::city($entry->company->profile?->address?->city),
            'recipient' => ($entry->requested_by ? User::find($entry->requested_by)?->name : null) ?? $entry->paid_to,
            'words' => ucfirst((new NumberFormatter('id', NumberFormatter::SPELLOUT))->format(intdiv($entry->amount, 100))) . ' rupiah',
        ]);
    }
}
