<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\ReceiptTemplate;
use Illuminate\Http\Response;

class PrinterController extends Controller
{
    public function show(): Response
    {
        return response()->view('pos.printer', ['width' => ReceiptTemplate::query()->findOrFail(1)->paper_width])
            ->header('Cache-Control', 'private, no-store');
    }
}
