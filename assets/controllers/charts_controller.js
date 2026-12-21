import { Controller } from '@hotwired/stimulus';
import { reducedMotion } from '../lib/motion.js';

// Same colours as --muted and --text in tokens.css: a canvas cannot read CSS variables
const MUTED = '#5b6875';
const TEXT = '#15212b';
const FONT = '"Instrument Sans Variable", system-ui, sans-serif';

/**
 * Common look of the Chart.js charts. PHP (DashboardCharts) gives the data and the options;
 * this controller adds what JSON cannot contain: functions and a small plugin.
 */
export default class extends Controller {
    /** Called before a chart is created and each time its data changes. */
    style({ target, detail }) {
        const { options } = detail;
        const datasets = (detail.config?.data ?? detail.data).datasets;

        options.color = MUTED;
        options.font = { family: FONT, size: 12.5 };
        if (reducedMotion()) options.animation = false;
        for (const scale of Object.values(options.scales ?? {})) {
            scale.border ??= { display: false };
            scale.ticks = { color: MUTED, font: { family: FONT, size: 12.5 }, ...scale.ticks };
        }

        options.plugins.tooltip = {
            backgroundColor: TEXT,
            borderColor: TEXT,
            borderWidth: 1,
            padding: 10,
            titleColor: '#ffffff',
            bodyColor: '#ffffff',
            titleFont: { family: FONT, weight: 600 },
            bodyFont: { family: FONT },
            usePointStyle: true,
            boxPadding: 4,
            // Workload chart: the bar is in points, the tooltip also says how many tickets
            filter: (item) => !datasets[item.datasetIndex].counts || item.raw > 0,
            callbacks: datasets[0].counts && {
                label: ({ dataset, dataIndex, raw }) => ` ${dataset.label} : ${dataset.counts[dataIndex]} ticket${dataset.counts[dataIndex] > 1 ? 's' : ''}, ${raw} point${raw > 1 ? 's' : ''}`,
            },
        };

        if (detail.config) detail.config.plugins = [valueLabels];
        target.style.cursor = 'default';
    }
}

/** Writes the number at the end of each bar (simple bars), or the total (stacked bars). */
const valueLabels = {
    id: 'valueLabels',
    afterDatasetsDraw(chart) {
        const { ctx, options, data } = chart;
        const stacked = Boolean(data.datasets[0].counts);
        if (!options.plugins.valueLabels?.enabled && !stacked) return;

        const horizontal = options.indexAxis === 'y';
        ctx.save();
        ctx.fillStyle = TEXT;
        ctx.font = `600 13px ${FONT}`;
        ctx.textAlign = horizontal ? 'left' : 'center';
        ctx.textBaseline = horizontal ? 'middle' : 'bottom';
        data.labels.forEach((_, index) => {
            const total = data.datasets.reduce((sum, dataset) => sum + dataset.data[index], 0);
            // Stacked: the last drawn segment gives the end of the bar
            const bars = data.datasets.map((_dataset, i) => chart.getDatasetMeta(i).data[index]);
            const end = horizontal ? Math.max(...bars.map((bar) => bar.x)) : bars[0].y;
            if (horizontal) ctx.fillText(total, end + 8, bars[0].y);
            else ctx.fillText(total, bars[0].x, end - 6);
        });
        ctx.restore();
    },
};
