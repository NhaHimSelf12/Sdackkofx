(function () {
  /**
   * SdachKoFX Pro Institutional Chart Annotator
   * Renders price-axis calibrated OB/Supply/Demand zones, FVGs, BOS/CHoCH/Liquidity lines,
   * diagonal Trendlines, TradingView-style Long/Short Risk-Reward Box (Key Entry, SL, TP1-3),
   * and Projected Price Path Arrows directly over uploaded chart screenshots.
   */

  function formatPrice(val, precision) {
    if (typeof val !== 'number' || Number.isNaN(val)) return '';
    return val.toFixed(Math.max(0, Math.min(5, precision || 2)));
  }

  function roundRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, Math.abs(w) / 2, Math.abs(h) / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
  }

  function drawPill(ctx, text, x, y, bg, fg, align, fontSize) {
    const fs = fontSize || 11;
    ctx.save();
    ctx.font = '700 ' + fs + 'px "JetBrains Mono", Inter, system-ui, sans-serif';
    const padX = Math.round(fs * 0.58);
    const h = Math.round(fs * 1.65);
    const w = Math.ceil(ctx.measureText(text).width) + padX * 2;
    let drawX = x;
    if (align === 'right') drawX = x - w;
    else if (align === 'center') drawX = x - w / 2;
    const drawY = y - h / 2;

    ctx.shadowColor = 'rgba(0,0,0,0.45)';
    ctx.shadowBlur = 6;
    ctx.fillStyle = bg;
    roundRect(ctx, drawX, drawY, w, h, 4);
    ctx.fill();

    ctx.shadowBlur = 0;
    ctx.fillStyle = fg;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, drawX + padX, y + 0.5);
    ctx.restore();
    return { x: drawX, y: drawY, w: w, h: h };
  }

  function drawArrowHead(ctx, fromX, fromY, toX, toY, size, color) {
    const angle = Math.atan2(toY - fromY, toX - fromX);
    ctx.save();
    ctx.fillStyle = color;
    ctx.beginPath();
    ctx.moveTo(toX, toY);
    ctx.lineTo(toX - size * Math.cos(angle - Math.PI / 6), toY - size * Math.sin(angle - Math.PI / 6));
    ctx.lineTo(toX - size * Math.cos(angle + Math.PI / 6), toY - size * Math.sin(angle + Math.PI / 6));
    ctx.closePath();
    ctx.fill();
    ctx.restore();
  }

  function drawAnnotations(ctx, W, H, ann, layers) {
    if (!ann || !ann.plot_box || !ann.visible_price_high || !ann.visible_price_low) return;
    const show = Object.assign({ zones: true, levels: true, trendlines: true, plan: true, path: true }, layers || {});

    const pb = ann.plot_box;
    const px1 = (pb.x1 / 1000) * W;
    const py1 = (pb.y1 / 1000) * H;
    const px2 = (pb.x2 / 1000) * W;
    const py2 = (pb.y2 / 1000) * H;
    const plotW = Math.max(40, px2 - px1);
    const plotH = Math.max(40, py2 - py1);

    const pHigh = Number(ann.visible_price_high);
    const pLow = Number(ann.visible_price_low);
    const pSpan = pHigh - pLow;
    if (pSpan <= 0) return;

    const prec = Number(ann.precision ?? 2);
    const scale = Math.max(0.75, Math.min(1.35, W / 640));
    const fs = Math.round(10.5 * scale);

    const xOf = (nx) => (Math.max(0, Math.min(1000, Number(nx))) / 1000) * W;
    const rawYOfPrice = (price) => py1 + ((pHigh - Number(price)) / pSpan) * plotH;
    const yOfPrice = (price) => {
      const raw = rawYOfPrice(price);
      const minY = py1 + 8 * scale;
      const maxY = py2 - 8 * scale;
      return {
        y: Math.max(minY, Math.min(maxY, raw)),
        clamped: raw < minY ? 'up' : (raw > maxY ? 'down' : null),
      };
    };

    // Clip major drawings cleanly to canvas bounds
    ctx.save();

    // ---------- 1. Institutional POI Zones (Order Block / Supply / Demand / FVG) ----------
    if (show.zones && Array.isArray(ann.zones)) {
      ann.zones.forEach((z) => {
        const top = yOfPrice(z.price_high).y;
        const bot = yOfPrice(z.price_low).y;
        const zx1 = Math.max(px1, xOf(z.x1 ?? pb.x1));
        const zx2 = Math.min(px2, xOf(z.x2 ?? pb.x2));
        const zw = Math.max(36, zx2 - zx1);
        const zh = Math.max(12 * scale, Math.abs(bot - top));
        const zy = Math.min(top, bot);

        const type = String(z.type || '').toLowerCase();
        let fill = 'rgba(245, 158, 11, 0.18)';
        let stroke = '#F59E0B';
        let badgeBg = 'rgba(217, 119, 6, 0.92)';
        let dashed = false;

        if (type === 'fvg') {
          fill = 'rgba(139, 92, 246, 0.22)';
          stroke = '#A78BFA';
          badgeBg = 'rgba(109, 40, 217, 0.92)';
          dashed = true;
        } else if (type === 'demand' || (type === 'order_block' && ann.direction === 'buy')) {
          fill = 'rgba(61, 214, 140, 0.20)';
          stroke = '#3DD68C';
          badgeBg = 'rgba(16, 150, 92, 0.94)';
        } else if (type === 'supply' || (type === 'order_block' && ann.direction === 'sell')) {
          fill = 'rgba(240, 97, 109, 0.20)';
          stroke = '#F0616D';
          badgeBg = 'rgba(214, 52, 71, 0.94)';
        }

        ctx.save();
        ctx.fillStyle = fill;
        ctx.strokeStyle = stroke;
        ctx.lineWidth = Math.max(1.2, 1.5 * scale);
        if (dashed) ctx.setLineDash([5 * scale, 3 * scale]);
        ctx.fillRect(zx1, zy, zw, zh);
        ctx.strokeRect(zx1, zy, zw, zh);
        ctx.restore();

        if (z.label) {
          drawPill(ctx, String(z.label).toUpperCase(), zx1 + 6 * scale, zy + Math.min(zh / 2, 11 * scale), badgeBg, '#FFFFFF', 'left', Math.max(9, fs - 1));
        }
      });
    }

    // ---------- 2. TradingView-Style Long/Short Position Tool (Key Entry / SL / TP1-3) ----------
    const plan = ann.plan;
    const entryX = Math.max(px1 + plotW * 0.45, Math.min(px2 - 36 * scale, xOf(ann.entry_marker?.x ?? (pb.x1 + (pb.x2 - pb.x1) * 0.72))));
    if (show.plan && plan && plan.entry && plan.stop_loss && plan.take_profit) {
      const ePt = yOfPrice(plan.entry);
      const slPt = yOfPrice(plan.stop_loss);
      const tp3Pt = yOfPrice(plan.take_profit);
      const tp1Pt = plan.tp1 ? yOfPrice(plan.tp1) : null;
      const tp2Pt = plan.tp2 ? yOfPrice(plan.tp2) : null;

      const boxX = entryX;
      const boxW = Math.max(54 * scale, px2 - entryX);

      // Risk Box (Red: Entry -> SL)
      ctx.save();
      ctx.fillStyle = 'rgba(240, 97, 109, 0.22)';
      ctx.strokeStyle = 'rgba(240, 97, 109, 0.85)';
      ctx.lineWidth = 1.2 * scale;
      const rTop = Math.min(ePt.y, slPt.y);
      const rH = Math.max(6, Math.abs(slPt.y - ePt.y));
      ctx.fillRect(boxX, rTop, boxW, rH);
      ctx.strokeRect(boxX, rTop, boxW, rH);

      // Reward Box (Green: Entry -> TP3)
      ctx.fillStyle = 'rgba(61, 214, 140, 0.19)';
      ctx.strokeStyle = 'rgba(61, 214, 140, 0.88)';
      const wTop = Math.min(ePt.y, tp3Pt.y);
      const wH = Math.max(6, Math.abs(tp3Pt.y - ePt.y));
      ctx.fillRect(boxX, wTop, boxW, wH);
      ctx.strokeRect(boxX, wTop, boxW, wH);
      ctx.restore();

      // TP1 & TP2 subtle dashed dividers
      [
        { pt: tp1Pt, label: 'TP1', val: plan.tp1 },
        { pt: tp2Pt, label: 'TP2', val: plan.tp2 },
      ].forEach((item) => {
        if (!item.pt) return;
        ctx.save();
        ctx.strokeStyle = 'rgba(61, 214, 140, 0.72)';
        ctx.lineWidth = 1 * scale;
        ctx.setLineDash([4 * scale, 4 * scale]);
        ctx.beginPath();
        ctx.moveTo(boxX, item.pt.y);
        ctx.lineTo(px2, item.pt.y);
        ctx.stroke();
        ctx.restore();
      });

      // Full Key Entry horizontal line across right 60% of plot
      ctx.save();
      ctx.strokeStyle = '#38BDF8';
      ctx.lineWidth = 2 * scale;
      ctx.shadowColor = 'rgba(56, 189, 248, 0.65)';
      ctx.shadowBlur = 6;
      ctx.beginPath();
      ctx.moveTo(Math.max(px1, entryX - plotW * 0.25), ePt.y);
      ctx.lineTo(px2, ePt.y);
      ctx.stroke();
      ctx.restore();

      // Pulsing Key Entry Target Ring Marker
      ctx.save();
      ctx.strokeStyle = 'rgba(56, 189, 248, 0.5)';
      ctx.lineWidth = 2 * scale;
      ctx.beginPath();
      ctx.arc(entryX, ePt.y, 11 * scale, 0, Math.PI * 2);
      ctx.stroke();
      ctx.fillStyle = '#38BDF8';
      ctx.beginPath();
      ctx.arc(entryX, ePt.y, 4.5 * scale, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = '#FFFFFF';
      ctx.lineWidth = 1.5 * scale;
      ctx.stroke();
      ctx.restore();

      // R:R Pill centered inside Reward Box
      if (plan.risk_reward && wH >= 22 * scale) {
        drawPill(
          ctx,
          'R:R 1:' + Number(plan.risk_reward).toFixed(1),
          boxX + boxW / 2,
          wTop + wH / 2,
          'rgba(15, 23, 42, 0.86)',
          '#3DD68C',
          'center',
          Math.max(9, fs - 1)
        );
      }

      // Smart right-edge Price Tag Pills (with anti-overlap spacing)
      const tagX = Math.min(W - 4 * scale, px2 + Math.min(78 * scale, (W - px2) * 0.92));
      const tags = [
        { y: slPt.y, clamped: slPt.clamped, text: 'SL ' + formatPrice(plan.stop_loss, prec), bg: '#E11D48', fg: '#FFFFFF', priority: 1 },
        { y: ePt.y, clamped: ePt.clamped, text: (ann.execution === 'limit' ? 'LIMIT ' : 'ENTRY ') + formatPrice(plan.entry, prec), bg: '#0284C7', fg: '#FFFFFF', priority: 1 },
        { y: tp3Pt.y, clamped: tp3Pt.clamped, text: 'TP3 ' + formatPrice(plan.take_profit, prec), bg: '#15803D', fg: '#FFFFFF', priority: 1 },
      ];
      if (tp1Pt && Math.abs(tp1Pt.y - ePt.y) > 17 * scale && Math.abs(tp1Pt.y - tp3Pt.y) > 17 * scale) {
        tags.push({ y: tp1Pt.y, clamped: tp1Pt.clamped, text: 'TP1 ' + formatPrice(plan.tp1, prec), bg: 'rgba(22, 163, 74, 0.85)', fg: '#FFFFFF', priority: 2 });
      }
      if (tp2Pt && Math.abs(tp2Pt.y - ePt.y) > 17 * scale && Math.abs(tp2Pt.y - tp3Pt.y) > 17 * scale && (!tp1Pt || Math.abs(tp2Pt.y - tp1Pt.y) > 17 * scale)) {
        tags.push({ y: tp2Pt.y, clamped: tp2Pt.clamped, text: 'TP2 ' + formatPrice(plan.tp2, prec), bg: 'rgba(22, 163, 74, 0.85)', fg: '#FFFFFF', priority: 2 });
      }

      // De-collide Y positions cleanly
      tags.sort((a, b) => a.y - b.y);
      const minGap = Math.round(fs * 1.85);
      for (let i = 1; i < tags.length; i++) {
        if (tags[i].y - tags[i - 1].y < minGap) {
          tags[i].y = tags[i - 1].y + minGap;
        }
      }

      tags.forEach((t) => {
        const prefix = t.clamped === 'up' ? '↑ ' : (t.clamped === 'down' ? '↓ ' : '');
        const finalY = Math.max(py1 + 10 * scale, Math.min(py2 - 10 * scale, t.y));
        drawPill(ctx, prefix + t.text, tagX, finalY, t.bg, t.fg, 'right', fs);
      });
    }

    // ---------- 3. Horizontal Structure & Liquidity Levels (BOS / CHoCH / Liquidity / S&R) ----------
    if (show.levels && Array.isArray(ann.levels)) {
      ann.levels.forEach((lv) => {
        const pt = yOfPrice(lv.price);
        const lx1 = Math.max(px1, xOf(lv.x1 ?? pb.x1));
        const lx2 = Math.min(px2, xOf(lv.x2 ?? pb.x2));
        const type = String(lv.type || '').toLowerCase();

        let color = '#CBD5E1';
        let badgeBg = 'rgba(30, 41, 59, 0.92)';
        let badgeFg = '#F8FAFC';

        if (type === 'bos' || type === 'choch') {
          color = '#38BDF8';
          badgeBg = 'rgba(14, 116, 144, 0.92)';
        } else if (type === 'liquidity') {
          color = '#FBBF24';
          badgeBg = 'rgba(180, 83, 9, 0.94)';
          badgeFg = '#FEF3C7';
        } else if (type === 'resistance') {
          color = '#FB7185';
          badgeBg = 'rgba(159, 18, 57, 0.92)';
        } else if (type === 'support') {
          color = '#34D399';
          badgeBg = 'rgba(6, 95, 70, 0.92)';
        }

        ctx.save();
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.4 * scale;
        ctx.setLineDash([6 * scale, 4 * scale]);
        ctx.beginPath();
        ctx.moveTo(lx1, pt.y);
        ctx.lineTo(lx2, pt.y);
        ctx.stroke();
        ctx.restore();

        if (lv.label) {
          drawPill(ctx, String(lv.label).toUpperCase(), lx1 + 4 * scale, pt.y - 10 * scale, badgeBg, badgeFg, 'left', Math.max(9, fs - 1));
        }
      });
    }

    // ---------- 4. Diagonal Trendlines ----------
    if (show.trendlines && Array.isArray(ann.trendlines)) {
      ann.trendlines.forEach((tl) => {
        const tx1 = xOf(tl.x1);
        const ty1 = (Math.max(0, Math.min(1000, Number(tl.y1))) / 1000) * H;
        const tx2 = xOf(tl.x2);
        const ty2 = (Math.max(0, Math.min(1000, Number(tl.y2))) / 1000) * H;
        const style = String(tl.style || '').toLowerCase();
        const color = style === 'bullish' ? '#3DD68C' : (style === 'bearish' ? '#F59E0B' : '#38BDF8');

        ctx.save();
        ctx.strokeStyle = color;
        ctx.lineWidth = 2.2 * scale;
        ctx.shadowColor = color;
        ctx.shadowBlur = 6;
        ctx.beginPath();
        ctx.moveTo(tx1, ty1);
        ctx.lineTo(tx2, ty2);
        ctx.stroke();

        // Anchor dots
        ctx.shadowBlur = 0;
        [
          [tx1, ty1],
          [tx2, ty2],
        ].forEach(([dx, dy]) => {
          ctx.fillStyle = '#0F172A';
          ctx.beginPath();
          ctx.arc(dx, dy, 3.8 * scale, 0, Math.PI * 2);
          ctx.fill();
          ctx.strokeStyle = color;
          ctx.lineWidth = 1.8 * scale;
          ctx.stroke();
        });
        ctx.restore();

        if (tl.label) {
          drawPill(ctx, String(tl.label).toUpperCase(), (tx1 + tx2) / 2, (ty1 + ty2) / 2 - 12 * scale, 'rgba(15, 23, 42, 0.88)', color, 'center', Math.max(9, fs - 1));
        }
      });
    }

    // ---------- 5. Projected Price Trajectory Arrow ----------
    if (show.path && Array.isArray(ann.price_path) && ann.price_path.length >= 2) {
      const pts = ann.price_path.map((pt) => ({
        x: Math.max(px1 + 8, Math.min(px2 - 6, xOf(pt.x))),
        y: yOfPrice(pt.price).y,
      }));
      const arrowColor = ann.direction === 'buy' ? '#3DD68C' : (ann.direction === 'sell' ? '#FF5B6E' : '#38BDF8');

      ctx.save();
      ctx.strokeStyle = arrowColor;
      ctx.lineWidth = 2.6 * scale;
      ctx.lineJoin = 'round';
      ctx.lineCap = 'round';
      ctx.shadowColor = arrowColor;
      ctx.shadowBlur = 8;
      ctx.beginPath();
      ctx.moveTo(pts[0].x, pts[0].y);
      for (let i = 1; i < pts.length; i++) {
        ctx.lineTo(pts[i].x, pts[i].y);
      }
      ctx.stroke();
      ctx.restore();

      // Waypoint dots
      for (let i = 0; i < pts.length - 1; i++) {
        ctx.save();
        ctx.fillStyle = '#FFFFFF';
        ctx.strokeStyle = arrowColor;
        ctx.lineWidth = 2 * scale;
        ctx.beginPath();
        ctx.arc(pts[i].x, pts[i].y, 3.6 * scale, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
        ctx.restore();
      }

      const prev = pts[pts.length - 2];
      const last = pts[pts.length - 1];
      drawArrowHead(ctx, prev.x, prev.y, last.x, last.y, 11 * scale, arrowColor);
    }

    // ---------- 6. Subtle SdachKoFX Pro Markup Watermark Badge ----------
    const dirTag = ann.direction === 'buy' ? 'BUY PLAN' : (ann.direction === 'sell' ? 'SELL PLAN' : 'ANALYSIS');
    const wmText = 'SdachKoFX PRO · ' + (ann.symbol || 'CHART') + (ann.timeframe ? ' ' + ann.timeframe : '') + ' · ' + dirTag;
    drawPill(ctx, wmText, px1 + 8 * scale, py1 + 14 * scale, 'rgba(10, 13, 20, 0.84)', '#F8FAFC', 'left', Math.max(9, fs - 1));

    ctx.restore();
  }

  function renderToCanvas(img, canvas, ann, layers) {
    if (!img || !canvas || !img.clientWidth || !img.clientHeight) return;
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const w = img.clientWidth;
    const h = img.clientHeight;
    canvas.width = Math.round(w * dpr);
    canvas.height = Math.round(h * dpr);
    canvas.style.width = w + 'px';
    canvas.style.height = h + 'px';
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, w, h);
    drawAnnotations(ctx, w, h, ann, layers);
  }

  function exportAnnotatedPng(imgSrc, ann, layers, filename) {
    return new Promise((resolve, reject) => {
      const exportImg = new Image();
      exportImg.crossOrigin = 'anonymous';
      exportImg.onload = function () {
        try {
          const w = exportImg.naturalWidth || 1000;
          const h = exportImg.naturalHeight || 700;
          const out = document.createElement('canvas');
          out.width = w;
          out.height = h;
          const ctx = out.getContext('2d');
          ctx.drawImage(exportImg, 0, 0, w, h);
          drawAnnotations(ctx, w, h, ann, layers);
          const url = out.toDataURL('image/png');
          const a = document.createElement('a');
          a.href = url;
          a.download = filename || 'SdachKoFX-Chart-Markup.png';
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          resolve(true);
        } catch (err) {
          reject(err);
        }
      };
      exportImg.onerror = () => reject(new Error('Image CORS prevented direct PNG export'));
      exportImg.src = imgSrc;
    });
  }

  function initWidget(root) {
    const raw = root.dataset.annotations;
    if (!raw) return;
    let ann = null;
    try {
      ann = JSON.parse(raw);
    } catch (e) {
      return;
    }
    if (!ann || !ann.plot_box) return;

    const img = root.querySelector('.js-annotated-img');
    const canvas = root.querySelector('.js-annotated-canvas');
    if (!img || !canvas) return;

    const layers = { zones: true, levels: true, trendlines: true, plan: true, path: true };
    let showMarkup = true;

    const paint = () => {
      canvas.style.display = showMarkup ? 'block' : 'none';
      if (showMarkup) renderToCanvas(img, canvas, ann, layers);
    };

    if (img.complete && img.naturalWidth > 0) paint();
    img.addEventListener('load', paint);
    window.addEventListener('resize', paint, { passive: true });
    if (window.ResizeObserver) {
      new ResizeObserver(paint).observe(img);
    }

    // Annotated vs Original toggle
    root.querySelectorAll('.js-markup-mode').forEach((btn) => {
      btn.addEventListener('click', () => {
        showMarkup = btn.dataset.mode === 'annotated';
        root.querySelectorAll('.js-markup-mode').forEach((b) => {
          const active = b === btn;
          b.classList.toggle('bg-[var(--brand)]', active);
          b.classList.toggle('text-white', active);
          b.classList.toggle('text-[var(--muted)]', !active);
        });
        paint();
      });
    });

    // Layer toggles
    root.querySelectorAll('.js-layer-toggle').forEach((btn) => {
      btn.addEventListener('click', () => {
        const key = btn.dataset.layer;
        if (!key) return;
        layers[key] = !layers[key];
        btn.classList.toggle('opacity-45', !layers[key]);
        btn.classList.toggle('line-through', !layers[key]);
        if (!showMarkup) {
          showMarkup = true;
          root.querySelectorAll('.js-markup-mode').forEach((b) => {
            const active = b.dataset.mode === 'annotated';
            b.classList.toggle('bg-[var(--brand)]', active);
            b.classList.toggle('text-white', active);
            b.classList.toggle('text-[var(--muted)]', !active);
          });
        }
        paint();
      });
    });

    // Download PNG button
    const dlBtn = root.querySelector('.js-download-annotated');
    dlBtn?.addEventListener('click', () => {
      const sym = (ann.symbol || 'Chart').replace(/[^A-Za-z0-9_-]/g, '');
      exportAnnotatedPng(img.src, ann, showMarkup ? layers : { zones: false, levels: false, trendlines: false, plan: false, path: false }, 'SdachKoFX-' + sym + '-Analysis.png')
        .catch(() => {
          window.open(img.src, '_blank', 'noopener');
        });
    });

    // Fullscreen Zoom with intact HD annotations
    const zoomTrigger = root.querySelector('.js-zoom-annotated');
    zoomTrigger?.addEventListener('click', () => {
      if (typeof window.openVisionLightbox === 'function') {
        window.openVisionLightbox(img.src, showMarkup ? ann : null, layers);
      }
    });
  }

  window.SdachKoFXAnnotator = {
    renderToCanvas: renderToCanvas,
    initAll: function () {
      document.querySelectorAll('.js-chart-annotator').forEach(initWidget);
    },
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.SdachKoFXAnnotator.initAll());
  } else {
    window.SdachKoFXAnnotator.initAll();
  }
})();
