{{-- $rows أزواج: البيان وقيمته. --}}
<dl class="rows">
    @foreach ($rows as [$label, $value])
        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
    @endforeach
</dl>
