(function () {
  if (window.__kofxChristmasInit) return;
  window.__kofxChristmasInit = true;

  const SNOW_KEY = 'kofx-christmas-snow';
  const MINI_KEY = 'kofx-christmas-mini';

  const canvas = document.getElementById('kofxSnowCanvas');
  const dock = document.getElementById('kofxXmasDock');
  const snowToggleBtn = document.getElementById('kofxSnowToggle');
  const miniBtn = document.getElementById('kofxXmasMinimize');
  const burstTrigger = document.getElementById('kofxXmasBurstTrigger');

  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;

  let width = 0;
  let height = 0;
  let dpr = 1;
  let flakes = [];
  let sparkles = [];
  let rafId = null;
  let snowEnabled = localStorage.getItem(SNOW_KEY) !== 'off';
  let windTarget = 0;
  let windCurrent = 0;
  let lastMouseX = null;

  function isLightMode() {
    return document.documentElement.classList.contains('light');
  }

  function applyState() {
    document.documentElement.classList.toggle('kofx-snow-off', !snowEnabled);
    if (snowToggleBtn) {
      snowToggleBtn.classList.toggle('is-active', snowEnabled);
      snowToggleBtn.setAttribute('aria-pressed', snowEnabled ? 'true' : 'false');
      snowToggleBtn.title = snowEnabled ? 'Pause snowfall' : 'Enable snowfall';
    }
    if (snowEnabled && !rafId && !document.hidden) {
      loop();
    }
  }

  function applyMiniState() {
    if (!dock) return;
    const isMini = localStorage.getItem(MINI_KEY) === '1';
    dock.classList.toggle('is-mini', isMini);
  }

  function createFlake(randomY) {
    const roll = Math.random();
    const layer = roll < 0.22 ? 2 : (roll < 0.62 ? 1 : 0); // 2=crystal, 1=glow orb, 0=distant flurry
    const radius = layer === 2
      ? 4.2 + Math.random() * 3.8
      : (layer === 1 ? 1.8 + Math.random() * 2.2 : 0.9 + Math.random() * 1.2);

    return {
      layer: layer,
      x: Math.random() * width,
      y: randomY ? Math.random() * height : -14 - Math.random() * 30,
      r: radius,
      speedY: layer === 2 ? 0.65 + Math.random() * 0.75 : (layer === 1 ? 0.45 + Math.random() * 0.55 : 0.25 + Math.random() * 0.35),
      driftAmp: 0.25 + Math.random() * 0.65,
      driftFreq: 0.006 + Math.random() * 0.012,
      phase: Math.random() * Math.PI * 2,
      rot: Math.random() * Math.PI * 2,
      rotSpeed: (Math.random() - 0.5) * 0.025,
      alpha: layer === 2 ? 0.75 + Math.random() * 0.25 : (layer === 1 ? 0.45 + Math.random() * 0.4 : 0.28 + Math.random() * 0.32),
    };
  }

  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = Math.floor(width * dpr);
    canvas.height = Math.floor(height * dpr);
    canvas.style.width = width + 'px';
    canvas.style.height = height + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const targetCount = width < 640 ? 46 : (width < 1100 ? 72 : 95);
    if (flakes.length === 0) {
      for (let i = 0; i < targetCount; i++) {
        flakes.push(createFlake(true));
      }
    } else if (flakes.length < targetCount) {
      while (flakes.length < targetCount) flakes.push(createFlake(true));
    } else if (flakes.length > targetCount) {
      flakes.length = targetCount;
    }
  }

  function drawCrystal(x, y, r, rot, color, alpha) {
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(rot);
    ctx.strokeStyle = color;
    ctx.globalAlpha = alpha;
    ctx.lineWidth = Math.max(0.9, r * 0.16);
    ctx.lineCap = 'round';
    ctx.beginPath();
    for (let i = 0; i < 6; i++) {
      const a = (i * Math.PI) / 3;
      const cos = Math.cos(a);
      const sin = Math.sin(a);
      ctx.moveTo(0, 0);
      ctx.lineTo(cos * r, sin * r);
      // Tiny crystal branches
      const bx = cos * r * 0.62;
      const by = sin * r * 0.62;
      const bl = r * 0.28;
      ctx.moveTo(bx, by);
      ctx.lineTo(bx + Math.cos(a + 0.65) * bl, by + Math.sin(a + 0.65) * bl);
      ctx.moveTo(bx, by);
      ctx.lineTo(bx + Math.cos(a - 0.65) * bl, by + Math.sin(a - 0.65) * bl);
    }
    ctx.stroke();
    ctx.restore();
  }

  function spawnBurst(cx, cy) {
    const colors = ['#fbbf24', '#ff5b6e', '#3dd68c', '#bae6fd', '#ffffff'];
    for (let i = 0; i < 28; i++) {
      const angle = (Math.PI * 2 * i) / 28 + (Math.random() - 0.5) * 0.35;
      const speed = 1.6 + Math.random() * 3.8;
      sparkles.push({
        x: cx,
        y: cy,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 1.4,
        r: 2 + Math.random() * 3.2,
        color: colors[i % colors.length],
        life: 1,
        decay: 0.016 + Math.random() * 0.014,
        isStar: i % 3 === 0,
        rot: Math.random() * Math.PI,
      });
    }
    if (!rafId && !document.hidden) {
      loop();
    }
  }

  window.kofxChristmasBurst = spawnBurst;

  let frame = 0;
  function loop() {
    if ((!snowEnabled && sparkles.length === 0) || document.hidden) {
      rafId = null;
      return;
    }

    frame++;
    ctx.clearRect(0, 0, width, height);

    // Smooth breeze damping
    windCurrent += (windTarget - windCurrent) * 0.04;
    windTarget *= 0.94;

    const light = isLightMode();
    const orbColor = light ? '#60a5fa' : '#ffffff';
    const crystalColor = light ? '#3b82f6' : '#e0f2fe';

    if (snowEnabled) {
      for (let i = 0; i < flakes.length; i++) {
        const f = flakes[i];
        f.y += f.speedY;
        f.x += Math.sin(frame * f.driftFreq + f.phase) * f.driftAmp + windCurrent * (0.4 + f.layer * 0.45);
        f.rot += f.rotSpeed;

        if (f.y > height + 16) {
          flakes[i] = createFlake(false);
          continue;
        }
        if (f.x > width + 18) f.x = -14;
        if (f.x < -18) f.x = width + 14;

        if (f.layer === 2) {
          drawCrystal(f.x, f.y, f.r, f.rot, crystalColor, f.alpha);
        } else {
          ctx.save();
          ctx.globalAlpha = light ? f.alpha * 0.72 : f.alpha;
          ctx.fillStyle = orbColor;
          if (f.layer === 1) {
            ctx.shadowColor = light ? 'rgba(59, 130, 246, 0.35)' : 'rgba(186, 230, 253, 0.75)';
            ctx.shadowBlur = 6;
          }
          ctx.beginPath();
          ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
          ctx.fill();
          ctx.restore();
        }
      }
    }

    // Festive sparkle burst particles
    for (let i = sparkles.length - 1; i >= 0; i--) {
      const s = sparkles[i];
      s.x += s.vx;
      s.y += s.vy;
      s.vy += 0.06;
      s.vx *= 0.985;
      s.life -= s.decay;
      s.rot += 0.08;

      if (s.life <= 0) {
        sparkles.splice(i, 1);
        continue;
      }

      if (s.isStar) {
        drawCrystal(s.x, s.y, s.r * 1.5, s.rot, s.color, s.life);
      } else {
        ctx.save();
        ctx.globalAlpha = s.life;
        ctx.fillStyle = s.color;
        ctx.shadowColor = s.color;
        ctx.shadowBlur = 8;
        ctx.beginPath();
        ctx.arc(s.x, s.y, s.r, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      }
    }

    rafId = window.requestAnimationFrame(loop);
  }

  // Gentle cursor breeze interaction
  window.addEventListener('mousemove', function (e) {
    if (!snowEnabled) return;
    if (lastMouseX !== null) {
      const dx = e.clientX - lastMouseX;
      windTarget = Math.max(-2.2, Math.min(2.2, dx * 0.045));
    }
    lastMouseX = e.clientX;
  }, { passive: true });

  window.addEventListener('resize', resize, { passive: true });

  document.addEventListener('visibilitychange', function () {
    if (document.hidden && rafId) {
      cancelAnimationFrame(rafId);
      rafId = null;
    } else if (!document.hidden && snowEnabled && !rafId) {
      loop();
    }
  });

  snowToggleBtn?.addEventListener('click', function (e) {
    e.stopPropagation();
    snowEnabled = !snowEnabled;
    localStorage.setItem(SNOW_KEY, snowEnabled ? 'on' : 'off');
    if (!snowEnabled) {
      ctx.clearRect(0, 0, width, height);
    }
    applyState();
  });

  miniBtn?.addEventListener('click', function (e) {
    e.stopPropagation();
    if (!dock) return;
    const nextMini = !dock.classList.contains('is-mini');
    localStorage.setItem(MINI_KEY, nextMini ? '1' : '0');
    applyMiniState();
  });

  burstTrigger?.addEventListener('click', function () {
    if (dock && dock.classList.contains('is-mini')) {
      localStorage.setItem(MINI_KEY, '0');
      applyMiniState();
    }
    const rect = burstTrigger.getBoundingClientRect();
    spawnBurst(rect.left + rect.width / 2, rect.top + rect.height / 2);
  });

  resize();
  applyMiniState();
  applyState();
})();
