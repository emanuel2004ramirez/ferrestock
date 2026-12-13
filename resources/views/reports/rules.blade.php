<details class="content-card print:hidden">
    <summary class="font-semibold">Qué incluye este reporte y cómo se calcula</summary>
    <ul class="list-disc ps-5 mt-2">
        @foreach ($rules as $rule)
            <li>{{ $rule }}</li>
        @endforeach
    </ul>
</details>
