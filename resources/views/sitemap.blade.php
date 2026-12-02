{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($staticPages as $path)
    <url>
        <loc>{{ url($path) }}</loc>
        <changefreq>{{ $path === '/catalog' ? 'hourly' : 'weekly' }}</changefreq>
    </url>
@endforeach
@foreach ($products as $product)
    <url>
        <loc>{{ route('catalog.show', $product) }}</loc>
        <lastmod>{{ $product->updated_at->toW3cString() }}</lastmod>
    </url>
@endforeach
</urlset>
