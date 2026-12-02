<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function __invoke()
    {
        $xml = Cache::remember('sitemap_xml', 3600, function () {
            $products = Product::query()
                ->whereRaw('amount - reserved > 0')
                ->select(['id', 'updated_at'])
                ->orderBy('id')
                ->get();

            return view('sitemap', [
                'products' => $products,
                'staticPages' => ['/', '/catalog', '/about', '/delivery', '/contacts'],
            ])->render();
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
