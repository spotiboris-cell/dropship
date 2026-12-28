<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<url><loc>{{ route('home') }}</loc></url>
@foreach ($categories as $category)
<url><loc>{{ $category->url() }}</loc></url>
@endforeach
@foreach ($pages as $page)
<url><loc>{{ route('page', $page->slug) }}</loc></url>
@endforeach
@foreach ($products as $product)
<url><loc>{{ $product->url() }}</loc><lastmod>{{ $product->updated_at->toDateString() }}</lastmod></url>
@endforeach
</urlset>
