{{-- SdachKoFX · Merry Christmas Snowfall & Twinkling Lights Overlay --}}
<link rel="stylesheet" href="{{ asset('css/christmas.css') }}?v=1">

<!-- Top Twinkling Holiday Fairy Lights -->
<div class="kofx-xmas-lights" aria-hidden="true">
  @php $bulbColors = ['c-red', 'c-gold', 'c-green', 'c-blue']; @endphp
  @for($b = 0; $b < 24; $b++)
    <span class="kofx-bulb {{ $bulbColors[$b % 4] }}"></span>
  @endfor
</div>

<!-- 60fps Layered Snowfall Canvas -->
<canvas id="kofxSnowCanvas" aria-hidden="true"></canvas>

<!-- Floating Interactive Merry Christmas Badge -->
<div id="kofxXmasDock" class="kofx-xmas-dock {{ ($dockPosition ?? 'right') === 'left' ? 'is-left' : '' }}" role="region" aria-label="Merry Christmas theme controls">
  <div class="kofx-xmas-pill">
    <button type="button" id="kofxXmasBurstTrigger" class="kofx-xmas-trigger" title="Merry Christmas! Click for festive sparkle">
      <span class="kofx-xmas-emblem" aria-hidden="true">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none">
          <path d="M12 2L14 6.5H10L12 2Z" fill="#FEF08A"/>
          <path d="M12 5L7 12H10L6 18H18L14 12H17L12 5Z" fill="#FFFFFF"/>
          <rect x="10.8" y="18" width="2.4" height="3.5" rx="0.8" fill="#FEF08A"/>
        </svg>
      </span>
      <span class="kofx-xmas-copy">
        <span class="kofx-xmas-title">Merry Christmas</span>
        <span class="kofx-xmas-sub">SdachKoFX · Holiday</span>
      </span>
    </button>
    <div class="kofx-xmas-actions">
      <button type="button" id="kofxSnowToggle" class="kofx-xmas-btn is-active" aria-label="Toggle snowfall" title="Toggle snowfall">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <line x1="12" y1="2" x2="12" y2="22"/>
          <line x1="2" y1="12" x2="22" y2="12"/>
          <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
          <line x1="19.07" y1="4.93" x2="4.93" y2="19.07"/>
        </svg>
      </button>
      <button type="button" id="kofxXmasMinimize" class="kofx-xmas-btn" aria-label="Minimize festive badge" title="Minimize">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
          <line x1="5" y1="12" x2="19" y2="12"/>
        </svg>
      </button>
    </div>
  </div>
</div>

<script src="{{ asset('js/christmas.js') }}?v=1" defer></script>
