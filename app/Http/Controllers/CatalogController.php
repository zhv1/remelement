<?php

namespace App\Http\Controllers;

use App\Models\Carsrc;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogSearchService;
use App\Services\SimilarProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class CatalogController extends Controller
{
    public function __construct(
        protected CatalogSearchService $search,
        protected SimilarProductService $similarProducts,
    ) {}

    public function index(Request $request)
    {
        $query = Product::query();

        if ($request->filled('search')) {
            $this->search->apply($query, (string) $request->search);
        }

        if ($request->filled('category')) {
            $query->where('category_slug', $request->category);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('partname')) {
            $query->where('partname_name', $request->partname);
        }

        $inStock = $request->has('in_stock')
            ? $request->boolean('in_stock')
            : true;

        if ($inStock) {
            $query->whereRaw('amount - reserved > 0');
        }

        if ($request->filled('price_min')) {
            $query->where('price', '>=', $request->price_min);
        }
        if ($request->filled('price_max')) {
            $query->where('price', '<=', $request->price_max);
        }

        if ($request->filled('carsrc_id')) {
            $query->where('carsrc_id', $request->carsrc_id);
        }

        $sort = $request->get('sort', 'newest');
        match ($sort) {
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'name_asc' => $query->orderBy('name', 'asc'),
            default => $query->orderBy('created_at', 'desc'),
        };

        $products = $query->paginate(24)->withQueryString();

        $categories = Cache::remember('catalog_categories', 3600, function () {
            $slugsWithProducts = Product::whereRaw('amount - reserved > 0')
                ->whereNotNull('category_slug')
                ->distinct()
                ->pluck('category_slug');

            return Category::whereIn('slug', $slugsWithProducts)
                ->orderBy('sort_order')
                ->get();
        });

        $partnames = Cache::remember('catalog_partnames_v3', 3600, function () {
            return Product::whereRaw('amount - reserved > 0')
                ->whereNotNull('partname_name')
                ->where('partname_name', '!=', '')
                ->selectRaw('partname_name as name, COUNT(*) as count')
                ->groupBy('partname_name')
                ->orderBy('partname_name')
                ->get()
                ->map(fn ($row) => ['name' => $row->name, 'count' => (int) $row->count])
                ->all();
        });

        $carsrcs = Carsrc::orderBy('mark')->orderBy('model')->get(['id', 'mark', 'model', 'year']);

        return Inertia::render('Catalog/Index', [
            'products' => $products,
            'categories' => $categories,
            'partnames' => $partnames,
            'carsrcs' => $carsrcs,
            'filters' => $request->only([
                'search', 'category', 'type', 'in_stock',
                'price_min', 'price_max', 'carsrc_id', 'partname', 'sort',
            ]) + ['in_stock' => $inStock],
        ]);
    }

    public function show(Product $product)
    {
        $product->load('carsrc');

        return Inertia::render('Catalog/Show', [
            'product' => $product,
            'similar' => $this->similarProducts->find($product, 8),
        ]);
    }

    public function suggest(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['suggestions' => []]);
        }

        $query = Product::query()->whereRaw('amount - reserved > 0');
        $this->search->apply($query, $q);

        $products = $query->latest()
            ->limit(7)
            ->get(['id', 'name', 'price', 'pictures_urls']);

        return response()->json([
            'suggestions' => $products->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'url' => route('catalog.show', $p),
                'image' => $p->pictures_urls[0] ?? null,
            ]),
        ]);
    }
}
