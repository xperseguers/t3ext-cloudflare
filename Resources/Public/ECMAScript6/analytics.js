import {Chart, registerables} from '@causal/cloudflare/contrib/chartjs.js';

Chart.register(...registerables);

const THREAT_COLORS = {
    'bic.ban.unknown': '#2f7bbf',
    'hot.ban.unknown': '#666666',
    'macro.ban.unknown': '#f68b1f',
    'macro.chl.captchaFail': '#009900',
    'macro.chl.jschlFail': '#9545E5',
    'user.ban.ip': '#ff3300',
};

class CloudflareAnalytics {
    constructor(root) {
        this.root = root;
        this.config = JSON.parse(root.dataset.config);
        this.labels = this.config.labels;
        this.charts = {};
        this.zoneSelect = document.getElementById('zone');
        this.periodSelect = document.getElementById('period');

        this.initTabs();
        this.zoneSelect.addEventListener('change', () => this.reload());
        this.periodSelect.addEventListener('change', () => this.reload());
        this.reload();
    }

    initTabs() {
        const tabs = this.root.querySelectorAll('.tabs a');
        tabs.forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                tabs.forEach((other) => other.parentElement.classList.remove('active'));
                link.parentElement.classList.add('active');
                this.root.querySelectorAll('.tab-content').forEach((content) => {
                    content.style.display = '#' + content.id === link.getAttribute('href') ? 'block' : 'none';
                });
            });
        });
        this.root.querySelector('#requests').style.display = 'block';
    }

    async reload() {
        const zone = this.zoneSelect.value;
        const since = this.periodSelect.value;
        const url = this.config.dataUrl.replace('_ZONE_', encodeURIComponent(zone)).replace('_SINCE_', encodeURIComponent(since));

        const response = await fetch(url, {credentials: 'same-origin'});
        const data = await response.json();
        if (!data) {
            return;
        }
        this.timeseries = data.timeseries;
        this.totals = data.totals;

        this.periodSelect.innerHTML = '';
        Object.entries(data.periods).forEach(([value, label]) => {
            this.periodSelect.append(new Option(label, value));
        });
        this.periodSelect.value = since;

        this.createCacheGraph('chartRequests', 'requests');
        this.createCacheGraph('chartBandwidth', 'bandwidth');
        this.createSimpleGraph('chartUniques', 'uniques');
        this.createThreatsGraph('chartThreats');

        this.createDonut('donutBandwidth',
            [this.labels.cached, this.labels.uncached],
            [data.totals.bandwidth.cached, data.totals.bandwidth.uncached],
            ['#9bca3e', '#ebebeb'], true);
        const types = Object.entries(data.totals.requests.content_type);
        this.createDonut('donutContentType', types.map((t) => t[0]), types.map((t) => t[1]));
        this.createDonut('donutSsl',
            [this.labels.encrypted, this.labels.unencrypted],
            [data.totals.requests.ssl.encrypted, data.totals.requests.ssl.unencrypted],
            ['#2f7bbf', '#ebebeb'], true);

        this.root.querySelectorAll('.blocks small').forEach((el) => {
            el.textContent = data.period;
        });
    }

    createSimpleGraph(elementId, key) {
        this.createGraph(elementId, key, [
            this.dataset('#2f7bbf', this.labels[key], this.timeseries.map((o) => o[key].all)),
        ]);
    }

    createCacheGraph(elementId, key) {
        this.createGraph(elementId, key, [
            this.dataset('#f68b1f', this.labels.cached, this.timeseries.map((o) => o[key].cached)),
            this.dataset('#2f7bbf', this.labels.uncached, this.timeseries.map((o) => o[key].uncached)),
        ]);
    }

    createThreatsGraph(elementId) {
        const types = {};
        this.timeseries.forEach((o) => {
            Object.entries(o.threats.type).forEach(([type, threat]) => {
                types[type] = threat.name;
            });
        });
        const datasets = Object.entries(types).map(([type, name]) => this.dataset(
            THREAT_COLORS[type] || this.hashColor(type),
            name,
            this.timeseries.map((o) => (o.threats.type[type] ? o.threats.type[type].all : 0))
        ));
        this.createGraph(elementId, 'threats', datasets);
    }

    hashColor(text) {
        const hash = text.split('').reduce((h, c) => (h * 31 + c.charCodeAt(0)) | 0, 7);
        return '#' + ((hash >>> 0) % 0xffffff).toString(16).padStart(6, '0');
    }

    dataset(color, label, data) {
        return {
            label,
            data,
            borderColor: color,
            backgroundColor: color + '33',
            borderWidth: 3,
            fill: true,
            tension: 0.2,
            pointBackgroundColor: color,
            pointBorderColor: 'rgba(255,255,255,0.6)',
            pointRadius: 3,
        };
    }

    formatDate(since) {
        return new Date(since).toLocaleString(undefined, {
            day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
        });
    }

    canvasFor(elementId) {
        if (this.charts[elementId]) {
            this.charts[elementId].destroy();
        }
        const container = this.root.querySelector('#' + elementId);
        container.innerHTML = '';
        const canvas = document.createElement('canvas');
        container.append(canvas);
        return canvas;
    }

    createGraph(elementId, key, datasets) {
        this.charts[elementId] = new Chart(this.canvasFor(elementId), {
            type: 'line',
            data: {labels: this.timeseries.map((o) => this.formatDate(o.since)), datasets},
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {mode: 'index', intersect: false},
                scales: {
                    x: {ticks: {maxTicksLimit: 12}},
                    y: {beginAtZero: true, title: {display: true, text: this.labels[key]}},
                },
                plugins: {legend: {position: 'bottom'}},
            },
        });

        ['C1', 'C2', 'C3'].forEach((suffix) => {
            this.root.querySelector('#' + key + suffix).textContent = this.totals[key][suffix.toLowerCase()];
        });
    }

    createDonut(elementId, labels, values, colors, showPercent = false) {
        const plugins = [];
        if (showPercent) {
            const total = values[0] + values[1];
            const text = (total > 0 ? Math.floor(values[0] * 100 / total) : 0) + '%';
            plugins.push({
                id: 'centerText',
                afterDraw(chart) {
                    const {ctx, chartArea: a} = chart;
                    ctx.save();
                    ctx.font = '20px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillStyle = '#333';
                    ctx.fillText(text, (a.left + a.right) / 2, (a.top + a.bottom) / 2);
                    ctx.restore();
                },
            });
        }
        this.charts[elementId] = new Chart(this.canvasFor(elementId), {
            type: 'doughnut',
            data: {labels, datasets: [{data: values, ...(colors ? {backgroundColor: colors} : {})}]},
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: colors ? '70%' : '50%',
                plugins: {legend: {display: !colors, position: 'right'}},
            },
            plugins,
        });
    }
}

const root = document.getElementById('cloudflare-analytics');
if (root) {
    new CloudflareAnalytics(root);
}
