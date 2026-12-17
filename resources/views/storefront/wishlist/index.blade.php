@php
    $mediaDisk = Storage::disk(config('filesystems.media_disk', 'public'));
    $isCustomerLoggedIn = auth('customer')->check();
    $breadcrumbs = $isCustomerLoggedIn
        ? [['label' => 'Tài khoản', 'url' => route('account.index')], ['label' => 'Sản phẩm yêu thích']]
        : [['label' => 'Sản phẩm yêu thích']];
@endphp

@if ($isCustomerLoggedIn)
    <x-storefront.account-layout title="Sản phẩm yêu thích" :breadcrumbs="$breadcrumbs" active="wishlist">
        @include('storefront.wishlist._content', ['entries' => $entries, 'mediaDisk' => $mediaDisk])
    </x-storefront.account-layout>
@else
    <x-layouts.storefront title="Sản phẩm yêu thích" :breadcrumbs="$breadcrumbs">
        @include('storefront.wishlist._content', ['entries' => $entries, 'mediaDisk' => $mediaDisk])
    </x-layouts.storefront>
@endif
