{{--
    Data table in the cart-table style.
    <x-storefront.table :headers="['Sản phẩm', ['label' => 'Thành tiền', 'numeric' => true]]" :empty="$rows->isEmpty()">
        <tr>...</tr>
    </x-storefront.table>
--}}
@props(['headers' => [], 'empty' => false, 'emptyText' => 'Chưa có dữ liệu.'])

<div class="table-wrap">
    <table {{ $attributes->class(['table']) }}>
        @if ($headers)
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        @php $header = is_array($header) ? $header : ['label' => $header]; @endphp
                        <th scope="col" class="{{ ! empty($header['numeric']) ? 'is-numeric' : '' }}">{{ $header['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody>
            @if ($empty)
                <tr><td class="table__empty" colspan="{{ max(count($headers), 1) }}">{{ $emptyText }}</td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>
