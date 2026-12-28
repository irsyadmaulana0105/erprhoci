<?php

namespace App\Http\Controllers\Rochi;

use App\Http\Controllers\Controller;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

class AttendancePosterController extends Controller
{
    public function __invoke(): View
    {
        $company = auth()->user()->currentCompany;

        abort_unless($company && auth()->user()->ownsCompany($company), 403);

        $url = rtrim(config('app.url'), '/') . '/absen';
        $svg = (new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd)))->writeString($url);

        return view('rochi.print.poster-absen', [
            'company' => $company->loadMissing('profile.address'),
            'url' => $url,
            'qr' => Str::after($svg, '?>'),
        ]);
    }
}
