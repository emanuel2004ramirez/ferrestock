// Mismos tipos de gráfico, paleta y opciones que el tablero del sistema POA.
import ApexCharts from 'apexcharts/area';
import 'apexcharts/bar';
import 'apexcharts/donut';
import 'apexcharts/features/legend';

const data = JSON.parse(document.getElementById('inicio-charts').textContent);
const money = (value) => 'L ' + Number(value).toLocaleString('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
// En los ejes se omiten los centavos para que las marcas no se encimen.
const axisMoney = (value) => 'L ' + Math.round(value).toLocaleString('es-HN');
// Los nombres los escriben los usuarios y el tooltip los inserta como HTML.
const escape = (value) => String(value).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

const theme = () => {
    const dark = document.documentElement.classList.contains('dark');

    return {
        dark,
        series: dark
            ? ['#312e81', '#065f46', '#5b21b6', '#b45309', '#9d174d', '#0e7490', '#4d7c0f', '#c2410c']
            : ['#008FFB', '#00E396', '#FEB019', '#FF4560', '#775DD0'],
        danger: dark ? '#b91c1c' : '#ef4444',
        text: dark ? '#cbd5e1' : undefined,
        dataLabel: dark ? '#f8fafc' : undefined,
        grid: dark ? '#334155' : '#f1f1f1',
        tooltip: dark ? 'dark' : 'light',
    };
};

const base = (colors, type, height) => ({
    chart: { type, height, fontFamily: 'Inter, sans-serif', toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent' },
    theme: { mode: colors.tooltip },
    colors: colors.series,
    grid: { borderColor: colors.grid, strokeDashArray: 4 },
    tooltip: { theme: colors.tooltip },
});

const textStyle = (colors) => ({ style: { colors: colors.text } });

const builders = {
    days: (colors) => ({
        ...base(colors, 'area', 320),
        series: [{ name: 'Ventas netas', data: data.sales.days.map((day) => [day.iso, day.net]) }],
        stroke: { curve: 'smooth', width: 5 },
        fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: colors.dark ? 0.5 : 0.7, opacityTo: 0.2, stops: [0, 90, 100] } },
        dataLabels: { enabled: false },
        grid: { borderColor: colors.grid, strokeDashArray: 4, xaxis: { lines: { show: true } } },
        xaxis: { type: 'datetime', labels: { ...textStyle(colors), format: 'dd/MM' } },
        yaxis: { labels: { ...textStyle(colors), formatter: axisMoney } },
        tooltip: { theme: colors.tooltip, x: { format: 'dd/MM/yyyy' }, y: { formatter: money } },
    }),
    methods: (colors) => {
        // Un pastel solo representa partes positivas.
        const rows = data.sales.methods.filter((row) => row.amount > 0);

        return {
            ...base(colors, 'donut', 320),
            series: rows.map((row) => row.amount),
            labels: rows.map((row) => row.name),
            plotOptions: {
                pie: {
                    donut: {
                        size: '70%',
                        labels: {
                            show: true,
                            value: { formatter: money },
                            total: { show: true, showAlways: false, label: 'Total', color: colors.dark ? '#e2e8f0' : undefined, formatter: (chart) => money(chart.globals.seriesTotals.reduce((sum, value) => sum + value, 0)) },
                        },
                    },
                },
            },
            legend: { position: 'bottom', offsetY: 0, labels: { colors: colors.text } },
            dataLabels: { formatter: (value) => Math.round(value) + '%', style: { colors: [colors.dataLabel] } },
            tooltip: { theme: colors.tooltip, y: { formatter: money } },
        };
    },
    products: (colors) => {
        const rows = data.sales.products;

        return {
            ...base(colors, 'bar', 320),
            series: [{ name: 'Monto neto', data: rows.map((row) => row.amount) }],
            plotOptions: { bar: { horizontal: true, borderRadius: 4, distributed: true } },
            dataLabels: { formatter: axisMoney, style: { fontSize: '12px', colors: [colors.dataLabel] } },
            legend: { show: false },
            xaxis: { categories: rows.map((row) => row.name), tickAmount: 4, labels: { ...textStyle(colors), formatter: axisMoney } },
            yaxis: { labels: { ...textStyle(colors), maxWidth: 140 } },
            tooltip: { theme: colors.tooltip, x: { formatter: (value, options) => escape(rows[options?.dataPointIndex]?.name ?? value) }, y: { formatter: money } },
        };
    },
    stock: (colors) => {
        const rows = data.stock.locations;
        // Son conteos: una marca por entero cuando el máximo es pequeño.
        const most = Math.max(1, ...rows.map((row) => row.ok + row.below));
        const height = Math.max(220, rows.length * 44 + 100);

        return {
            ...base(colors, 'bar', height),
            chart: { ...base(colors, 'bar', height).chart, stacked: true },
            colors: [colors.series[0], colors.danger],
            series: [
                { name: 'En nivel', data: rows.map((row) => row.ok) },
                { name: '⚠ Bajo el mínimo', data: rows.map((row) => row.below) },
            ],
            plotOptions: { bar: { horizontal: true, borderRadius: 4, barHeight: '50%' } },
            dataLabels: { enabled: false },
            xaxis: { categories: rows.map((row) => row.name), tickAmount: Math.min(most, 5), max: most > 5 ? undefined : most, labels: { ...textStyle(colors), formatter: (value) => Math.round(value) } },
            yaxis: { labels: { ...textStyle(colors), maxWidth: 160 } },
            legend: { position: 'bottom', labels: { colors: colors.text } },
            tooltip: { shared: true, intersect: false, theme: colors.tooltip, x: { formatter: (value, options) => escape(rows[options?.dataPointIndex]?.name ?? value) } },
        };
    },
};

let charts = [];

const render = () => {
    charts.forEach((chart) => chart.destroy());
    const colors = theme();
    charts = [...document.querySelectorAll('[data-chart]')].map((element) => {
        const chart = new ApexCharts(element, builders[element.dataset.chart](colors));
        chart.render();

        return chart;
    });
};

render();

// Vuelve a pintar al cambiar entre tema claro y oscuro.
new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
