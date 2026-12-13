@push('styles')
<style>
    @media print {
        body > aside, body > a, body > div > header, #contenido nav,
        #contenido [data-list-status] { display: none !important; }
        html body, #contenido, #contenido * { color: black !important; background: white !important; }
        body > div, #contenido { padding: 0 !important; }
        #contenido .content-card { box-shadow: none; padding: 0; }
        #contenido .table-scroll { overflow: visible; }
        #contenido th, #contenido td { white-space: normal; padding: 0.3rem; }
        #contenido tr { break-inside: avoid; }
        @page { size: landscape; margin: 12mm; }
    }
</style>
@endpush
