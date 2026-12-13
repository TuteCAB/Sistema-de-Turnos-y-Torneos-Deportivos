import {
    BarController, BarElement, CategoryScale, Chart, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip);

// Paleta validada (guía de visualización): una sola serie por gráfico, en el azul de la marca.
const SERIES = '#1f63ff';
const SERIES_FILL = 'rgba(31, 99, 255, 0.10)';
const TEXT_SECONDARY = '#64748b';
const GRID = '#eef2f7';

const formatters = {
    int: new Intl.NumberFormat('es-AR', { maximumFractionDigits: 0 }),
    money: new Intl.NumberFormat('es-AR', { style: 'currency', currency: 'ARS', maximumFractionDigits: 0 }),
    percent: new Intl.NumberFormat('es-AR', { maximumFractionDigits: 1 }),
};

const format = (kind, value) => kind === 'percent' ? `${formatters.percent.format(value)} %` : (formatters[kind] ?? formatters.int).format(value);

/**
 * Crea un gráfico sobre un <canvas>.
 * config: { type: 'line'|'bar', labels: [], data: [], label: string, format: 'int'|'money'|'percent', horizontal?: bool, max?: number }
 */
window.spChart = (canvas, config) => {
    const horizontal = config.type === 'bar' && config.horizontal;
    const valueAxis = horizontal ? 'x' : 'y';
    const categoryAxis = horizontal ? 'y' : 'x';

    return new Chart(canvas, {
        type: config.type,
        data: {
            labels: config.labels,
            datasets: [{
                label: config.label,
                data: config.data,
                borderColor: SERIES,
                backgroundColor: config.type === 'line' ? SERIES_FILL : SERIES,
                borderWidth: 2,
                fill: config.type === 'line',
                tension: 0.25,
                pointRadius: 0,
                pointHoverRadius: 5,
                pointHitRadius: 12,
                borderRadius: 4,
                borderSkipped: 'start',
                maxBarThickness: 28,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 250 },
            indexAxis: horizontal ? 'y' : 'x',
            interaction: { mode: 'index', intersect: false, axis: categoryAxis },
            plugins: {
                legend: { display: false }, // una sola serie: el título de la tarjeta la nombra
                tooltip: {
                    backgroundColor: '#0d1d37',
                    padding: 10,
                    displayColors: false,
                    callbacks: { label: (ctx) => `${config.label}: ${format(config.format, ctx.parsed[valueAxis])}` },
                },
            },
            scales: {
                [categoryAxis]: {
                    grid: { display: false },
                    border: { color: GRID },
                    ticks: { color: TEXT_SECONDARY, autoSkip: true, maxRotation: 0, font: { size: 11 } },
                },
                [valueAxis]: {
                    beginAtZero: true,
                    max: config.max,
                    grid: { color: GRID },
                    border: { display: false },
                    ticks: { color: TEXT_SECONDARY, precision: 0, maxTicksLimit: 5, font: { size: 11 }, callback: (v) => format(config.format, v) },
                },
            },
        },
    });
};
