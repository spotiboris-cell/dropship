<div style="display:grid;gap:1rem">
    <div class="adm-row" style="flex-wrap:wrap;gap:1rem 2rem">
        <x-admin::score :value="$draft->seo_score" />
        <div><span class="adm-muted">Model</span><br>{{ $draft->model }}</div>
        @if ($draft->warnings === [] || $draft->warnings === null)<x-admin::status tone="success">Nema podataka kojih nema kod dobavljača</x-admin::status>@endif
    </div>
    @if ($draft->warnings)
        <div role="alert"><x-admin::status tone="warning">Provjeri prije prihvaćanja</x-admin::status><ul style="margin-top:.4rem;padding-left:1.1rem;list-style:disc">@foreach ($draft->warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>
    @endif
    <x-admin::compare label="Naziv" :original="$product->original_name" :optimized="$draft->name" :max="80" />
    <x-admin::compare label="Opis" :original="$original" :optimized="$draft->description" />
    <x-admin::compare label="SEO naslov" :optimized="$draft->seo_title" :max="60" />
    <x-admin::compare label="Meta opis" :optimized="$draft->seo_description" :max="160" />
</div>
