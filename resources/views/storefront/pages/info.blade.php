<x-layouts.storefront :title="$title" :breadcrumbs="[['label' => $title]]">
    <div class="panel" style="max-width: 820px; margin: 0 auto;">
        <h1 style="margin-bottom: 12px;">{{ $title }}</h1>
        <p>{{ $content }}</p>
    </div>
</x-layouts.storefront>
