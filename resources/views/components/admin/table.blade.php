{{--
    Data table. Put it in the "flush" slot of <x-admin.card> for an edge-to-edge list.
    <x-admin.table :headers="['Mã', 'Tên', ['label' => 'Số tiền', 'numeric' => true], ['label' => '', 'width' => '1%']]" :empty="$rows->isEmpty()">
        <tr>...</tr>
    </x-admin.table>
--}}
@props(['headers' => [], 'empty' => false, 'emptyText' => 'Chưa có dữ liệu.'])

<div class="table-responsive">
    <table {{ $attributes->class(['table', 'table-vcenter', 'card-table']) }}>
        @if ($headers)
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        @php $header = is_array($header) ? $header : ['label' => $header]; @endphp
                        <th scope="col" class="{{ ! empty($header['numeric']) ? 'is-numeric' : '' }}" @if (! empty($header['width'])) style="width: {{ $header['width'] }}" @endif>{{ $header['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody>
            @if ($empty)
                <tr><td class="text-center text-secondary py-5" colspan="{{ max(count($headers), 1) }}">{{ $emptyText }}</td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>
