<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\ReceiptTemplate;
use App\Support\ReceiptTemplateData;
use Illuminate\Http\Response;

class PrinterController extends Controller
{
    public function show(): Response
    {
        return response()->view('pos.printer', ReceiptTemplateData::printStyle(ReceiptTemplate::query()->findOrFail(1)->snapshot()))
            ->header('Cache-Control', 'private, no-store');
    }
}
