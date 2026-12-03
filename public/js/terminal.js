/* SdachKoFX streaming terminal controller */
(function () {
    const root = document.getElementById('terminal');
    if (!root) return;

    const canvas = document.getElementById('terminalCanvas');
    const ctx = canvas ? canvas.getContext('2d') : null;
    const state = {
        tf: 'M15',
        data: null,
        layers: { fvg: true, volume: true, profile: true, trendlines: true, signals: true, bots: true },
        mouse: null,
    };
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));

    let timer = null;
    let countdownTimer = null;
    let fitW = 0;
    let fitH = 0;

    function fit() {
        if (!canvas || !ctx) return;
        const width = Math.max(1, canvas.clientWidth);
        const height = Math.max(1, canvas.clientHeight);
        if (width === fitW && height === fitH) return;
        fitW = width;
        fitH = height;
        const dpr = Math.min(devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        draw();
    }

    function priceY(p, min, max, h, top) {
        return top + ((max - p) / (max - min)) * h;
    }

    function nearestIndex(t, cs) {
        let best = 0;
        let d = Infinity;
        cs.forEach((c, i) => {
            const x = Math.abs(c.time - t);
            if (x < d) { d = x; best = i; }
        });
        return best;
    }

    function timeX(t, cs, cw, left) {
        return left + nearestIndex(t, cs) * cw + cw / 2;
    }

    function formatPrice(v) {
        const num = Number(v);
        if (!Number.isFinite(num)) return '—';
        return num >= 1000 ? num.toLocaleString(undefined, { maximumFractionDigits: 2 }) : num.toFixed(num < 10 ? 5 : 2);
    }

    function draw() {
        if (!canvas || !ctx || !state.data) return;
        const cs = state.data.candles || [];
        if (!cs.length) return;
        const w = canvas.clientWidth, h = canvas.clientHeight;
        const pad = { l: 12, r: 76, t: 24, b: 28 };
        const volH = state.layers.volume ? 92 : 0;
        const chartH = h - pad.t - pad.b - volH;
        const theme = getComputedStyle(document.documentElement);
        const chartBg = (theme.getPropertyValue('--chart-bg') || '#1d1d1d').trim();
        const chartGrid = (theme.getPropertyValue('--chart-grid') || 'rgba(255,255,255,.06)').trim();
        const chartText = (theme.getPropertyValue('--chart-text') || 'rgba(255,255,255,.46)').trim();
        const min = Math.min(...cs.map((c) => c.low));
        const max = Math.max(...cs.map((c) => c.high));
        const range = max - min || 1;
        const lo = min - range * 0.06;
        const hi = max + range * 0.06;
        const cw = (w - pad.l - pad.r) / cs.length;

        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = chartBg;
        ctx.fillRect(0, 0, w, h);
        ctx.strokeStyle = chartGrid;
        ctx.lineWidth = 1;
        ctx.font = '11px Arial';
        ctx.fillStyle = chartText;
        for (let i = 0; i <= 6; i++) {
            const y = pad.t + (i * chartH) / 6;
            ctx.beginPath();
            ctx.moveTo(pad.l, y);
            ctx.lineTo(w - pad.r, y);
            ctx.stroke();
            ctx.fillText(formatPrice(hi - ((hi - lo) * i) / 6), w - pad.r + 9, y + 4);
        }

        const maxVol = Math.max(1, ...cs.map((c) => c.volume || 0));
        cs.forEach((c, i) => {
            const x = pad.l + i * cw + cw / 2;
            const yo = priceY(c.open, lo, hi, chartH, pad.t);
            const yc = priceY(c.close, lo, hi, chartH, pad.t);
            const yh = priceY(c.high, lo, hi, chartH, pad.t);
            const yl = priceY(c.low, lo, hi, chartH, pad.t);
            const up = c.close >= c.open;
            const col = up ? '#72bc8f' : '#e97366';
            ctx.strokeStyle = col;
            ctx.beginPath();
            ctx.moveTo(x, yh);
            ctx.lineTo(x, yl);
            ctx.stroke();
            ctx.fillStyle = col;
            ctx.fillRect(x - Math.max(1, cw * 0.31), Math.min(yo, yc), Math.max(2, cw * 0.62), Math.max(1, Math.abs(yc - yo)));
            if (state.layers.volume) {
                const vh = ((c.volume || 0) / maxVol) * (volH - 16);
                ctx.globalAlpha = 0.35;
                ctx.fillRect(x - Math.max(1, cw * 0.28), h - pad.b - vh, Math.max(2, cw * 0.56), vh);
                ctx.globalAlpha = 1;
            }
        });
    }

    function renderPlan() {
        const d = state.data;
        const el = $('tradePlan');
        const p = d.primary_signal;
        if (d.feed.status === 'demo') {
            el.innerHTML = '<div class="terminal-empty">DEMO feed — no trade plan is generated.</div>';
            return;
        }
        if (!p) {
            el.innerHTML = '<div class="terminal-empty">No clear SMC/ICT/MSNR setup right now.<br>Staying flat is the plan.</div>';
            return;
        }
        const rr = p.risk_reward ? Number(p.risk_reward).toFixed(1) : '—';
        const up = p.direction === 'buy';
        const isLimit = String(p.note || '').includes('[LIMIT');
        el.innerHTML = `
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-1.5">
                    <span class="text-[12px] font-bold px-2.5 py-1 rounded-md ${up ? 'text-[var(--up)] bg-[var(--up)]/12 border border-[var(--up)]/25' : 'text-[var(--down)] bg-[var(--down)]/12 border border-[var(--down)]/25'}">${up ? 'BUY' : 'SELL'} ${esc(d.symbol)}</span>
                    <span class="text-[10px] font-bold px-2 py-1 rounded-md border ${isLimit ? 'text-[var(--warn)] border-[var(--warn)]/30 bg-[var(--warn)]/10' : 'text-[var(--brand)] border-[var(--brand)]/30 bg-[var(--brand)]/10'}">${isLimit ? 'LIMIT' : 'NOW'}</span>
                </div>
                <span class="num text-[11px] text-[var(--muted)]">Conf. ${esc(p.confidence)}%</span>
            </div>
            <dl class="grid grid-cols-2 gap-px rounded-lg overflow-hidden bg-[var(--line)] border border-[var(--line)] text-[12px]">
                <div class="bg-[var(--surface)] px-3 py-2.5"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-1">Entry</dt><dd class="num font-semibold">${formatPrice(p.entry)}</dd></div>
                <div class="bg-[var(--surface)] px-3 py-2.5"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-1">Stop loss</dt><dd class="num font-semibold text-[var(--down)]">${formatPrice(p.stop_loss)}</dd></div>
                <div class="bg-[var(--surface)] px-3 py-2.5"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-1">Take profit</dt><dd class="num font-semibold text-[var(--up)]">${formatPrice(p.take_profit)}</dd></div>
                <div class="bg-[var(--surface)] px-3 py-2.5"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-1">Risk : Reward</dt><dd class="num font-semibold">1 : ${rr}</dd></div>
            </dl>
            <p class="text-[12px] leading-relaxed text-[var(--muted)] mt-3 m-0">${esc(p.strategy)} · ${esc(p.note || 'Awaiting execution condition.')}</p>
        `;
    }

    function renderAnalysis() {
        const a = (state.data && state.data.analysis) || {};
        const list = $('analysisList');
        $('analysisMeta').textContent = a.confidence ? `${String(a.bias || '').toUpperCase()} · ${a.confidence}%` : '';
        const checks = (a.details && a.details.checks) || [];
        list.innerHTML = checks.length
            ? checks.map((c) => {
                const tone = (c.state === 'up' || c.state === 'buy')
                    ? 'text-[var(--up)]'
                    : ((c.state === 'down' || c.state === 'sell') ? 'text-[var(--down)]' : (c.state === 'info' ? 'text-[var(--brand)]' : 'text-[var(--warn)]'));
                return `<div class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <span class="text-[12px] text-[var(--muted)]">${esc(c.label)}</span>
                    <span class="text-[12px] font-medium ${tone}">${esc(c.value)}</span>
                </div>`;
            }).join('')
            : '<div class="terminal-empty">Run a scan to build the analysis.</div>';
        const v = (a.details && a.details.verdict) || a.summary || '';
        $('analysisVerdict').innerHTML = v
            ? `<span class="font-semibold ${a.bias === 'bullish' ? 'text-[var(--up)]' : (a.bias === 'bearish' ? 'text-[var(--down)]' : 'text-[var(--warn)]')}">${esc(String(a.bias || '').toUpperCase())} bias.</span> ${esc(v)}`
            : '';
    }

    function renderPanels() {
        const d = state.data;
        renderPlan();
        renderAnalysis();

        $('livePrice').textContent = formatPrice(d.price);
        $('liveChange').textContent = (d.change_pct >= 0 ? '+' : '') + Number(d.change_pct).toFixed(2) + '%';
        $('liveChange').className = (d.change_pct >= 0 ? 'up' : 'down') + ' num text-[11px] md:text-[12px] font-semibold px-1.5 py-0.5 rounded';

        const badge = $('feedBadge');
        badge.className = 'feed-chip feed-' + esc(d.feed.status) + ' h-10 inline-flex items-center gap-2 px-3.5 rounded-lg border text-[11px] font-semibold tracking-wider uppercase flex-1 md:flex-none justify-center';
        badge.innerHTML = '<span class="relative w-1.5 h-1.5 rounded-full bg-current pulse"></span>' + esc((d.feed.status + ' · ' + d.feed.source).toUpperCase());

        const bt = d.bot_trades || [];
        const bc = $('botCount');
        if (bc) bc.textContent = bt.filter((t) => t.status === 'open').length + ' open';
        const btl = $('botTrades');
        if (btl) {
            btl.innerHTML = bt.length ? bt.map((t) => {
                const buy = t.direction === 'buy';
                return `<div class="px-4 py-3 hover:bg-[var(--raised)]/40 transition-colors">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="inline-flex items-center gap-2">
                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded border ${buy ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10'}">${esc(String(t.direction).toUpperCase())}</span>
                            <span class="text-[12px] font-medium">${esc(t.bot || 'EA bot')} · ${esc(String(t.mode || '').toUpperCase())}</span>
                        </span>
                        <span class="num text-[11px] font-bold ${t.status === 'open' ? 'text-[var(--warn)]' : (Number(t.pnl) >= 0 ? 'text-[var(--up)]' : 'text-[var(--down)]')}">${t.status === 'open' ? 'OPEN' : (Number(t.pnl) >= 0 ? '+' : '') + Number(t.pnl).toFixed(2)}</span>
                    </div>
                    <div class="num flex items-center gap-3 text-[11px] text-[var(--muted)]">
                        <span>E <span class="text-[var(--text)]">${formatPrice(t.entry)}</span></span>
                        <span>SL <span class="text-[var(--down)]">${formatPrice(t.stop_loss)}</span></span>
                        <span>TP <span class="text-[var(--up)]">${formatPrice(t.take_profit)}</span></span>
                    </div>
                </div>`;
            }).join('') : '<div class="terminal-empty">No bot entries on this market yet.</div>';
        }

        const secondary = (d.signals || []).filter((s) => !s.is_primary);
        $('entryList').innerHTML = secondary.length ? secondary.map((s) => {
            const buy = s.direction === 'buy';
            return `<div class="px-4 py-3 hover:bg-[var(--raised)]/40 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="inline-flex items-center gap-2">
                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded border ${buy ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10'}">${esc(String(s.direction).toUpperCase())}</span>
                        <span class="text-[12px] font-medium">${esc(s.strategy)}</span>
                    </span>
                    <span class="num text-[11px] text-[var(--muted)]">${esc(s.confidence)}%</span>
                </div>
                <div class="num flex items-center gap-3 text-[11px] text-[var(--muted)]">
                    <span>E <span class="text-[var(--text)]">${formatPrice(s.entry)}</span></span>
                    <span>SL <span class="text-[var(--down)]">${formatPrice(s.stop_loss)}</span></span>
                    <span>TP <span class="text-[var(--up)]">${s.take_profit ? formatPrice(s.take_profit) : '—'}</span></span>
                </div>
            </div>`;
        }).join('') : '<div class="terminal-empty">No supporting entries — the primary plan stands alone.</div>';

        const f = d.overlays.fvg || [];
        $('fvgCount').textContent = f.length + ' zones';
        $('fvgList').innerHTML = f.slice().reverse().slice(0, 6).map((z) => {
            const bull = z.type === 'bullish';
            return `<div class="px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-1.5 h-1.5 rounded-full ${bull ? 'bg-[var(--up)]' : 'bg-[var(--down)]'}"></span>
                        <span class="text-[11px] font-semibold ${bull ? 'text-[var(--up)]' : 'text-[var(--down)]'}">${esc(z.type.charAt(0).toUpperCase() + z.type.slice(1))}</span>
                    </div>
                    <p class="num text-[11px] text-[var(--muted)] m-0">${formatPrice(z.bottom)} – ${formatPrice(z.top)}</p>
                </div>
            </div>`;
        }).join('') || '<div class="terminal-empty">No recent FVG.</div>';

        const p = d.overlays.volume_profile || [];
        $('volumeProfile').innerHTML = p.slice(0, 12).map((x) => `
            <div>
                <div class="flex items-center justify-between text-[11px] mb-1">
                    <span class="num text-[var(--muted)]">${formatPrice(x.price)}</span>
                    <span class="num">${esc(x.percent)}%</span>
                </div>
                <div class="h-1.5 rounded-full bg-[var(--raised)] overflow-hidden">
                    <div class="h-full rounded-full bg-[var(--brand)]" style="width:${Number(x.percent) || 0}%"></div>
                </div>
            </div>`).join('');

        const warn = $('terminalWarning');
        if (d.feed.status === 'demo') {
            warn.hidden = false;
            warn.textContent = 'DEMO feed: chart and signals must not be used for trading. ' + (d.feed.error || 'Configure a market provider.');
        } else {
            warn.hidden = true;
        }
    }

    async function load(fresh = false) {
        $('terminalStatus').textContent = 'Updating…';
        try {
            const r = await fetch(root.dataset.endpoint + '?timeframe=' + state.tf + (fresh ? '&fresh=1' : ''), { headers: { Accept: 'application/json' } });
            if (!r.ok) throw new Error('HTTP ' + r.status);
            state.data = await r.json();
            renderPanels();
            draw();
            $('terminalStatus').textContent = 'Updated ' + new Date().toLocaleTimeString();
            startCountdown();
        } catch (e) {
            $('terminalStatus').textContent = 'Feed error';
            const w = $('terminalWarning');
            w.hidden = false;
            w.textContent = 'Unable to update terminal: ' + e.message;
        }
    }

    function startCountdown() {
        clearInterval(countdownTimer);
        const tick = () => {
            if (!state.data) return;
            const left = Math.max(0, state.data.next_candle_at - Math.floor(Date.now() / 1000));
            const hh = Math.floor(left / 3600);
            const mm = Math.floor((left % 3600) / 60);
            const ss = left % 60;
            $('candleCountdown').textContent = (hh ? String(hh).padStart(2, '0') + ':' : '') + String(mm).padStart(2, '0') + ':' + String(ss).padStart(2, '0');
        };
        tick();
        countdownTimer = setInterval(tick, 1000);
    }

    document.querySelectorAll('.tf-button').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('.tf-button').forEach((x) => x.classList.remove('active'));
        b.classList.add('active');
        state.tf = b.dataset.timeframe;
        if (typeof window.renderTradingView === 'function') {
            window.renderTradingView(state.tf);
        }
        load(true);
    }));

    $('marketSelect').addEventListener('change', (e) => { location.href = e.target.value; });
    window.addEventListener('fx-theme-change', draw);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearInterval(timer);
            timer = null;
        } else {
            load(false);
            timer = setInterval(() => load(false), 5000);
        }
    });

    fit();
    load(true);
    timer = setInterval(() => load(false), 5000);
})();
