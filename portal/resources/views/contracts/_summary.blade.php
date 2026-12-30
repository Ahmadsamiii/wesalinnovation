{{-- $rows أزواج: البيان وقيمته. --}}
<dl class="rows">
    @foreach ($rows as [$label, $value])
        <div><dt>{{ $label }}</dt><dd>{{ \App\Support\Riyal::html($value) }}</dd></div>
    @endforeach
</dl>
