<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImageController extends Controller
{
    public function __invoke(Request $request, Product $product): BinaryFileResponse
    {
        abort_unless($request->user()?->is_active, 403);
        abort_unless($product->is_active || $request->user()->is_superadmin, 404);
        $path = $product->image_path;
        abort_unless(is_string($path) && preg_match('~^catalog-images/[A-Za-z0-9]+\.(jpe?g|png|webp)$~iD', $path), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);
        return response()->file($disk->path($path), ['Content-Type' => $mime, 'Content-Disposition' => 'inline']);
    }
}
