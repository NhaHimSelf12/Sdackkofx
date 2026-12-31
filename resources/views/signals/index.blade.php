@extends('layouts.app')

@section('title', 'Signals')
@section('subtitle', 'Entry signals from SMC, ICT, MSNR & Gemini 4 Neon Vision')

@push('styles')
<style>
  .sig-table thead th { position:sticky; top:0; z-index:2; background:var(--raised); }
  .sig-table .col-sticky { position:sticky; left:0; z-index:1; background:var(--surface); }
  .sig-table thead .col-sticky { z-index:3; background:var(--raised); }
  .sig-table tbody tr:hover .col-sticky { background:var(--raised); }
  .sig-table .col-sticky::after { content:''; position:absolute; top:0; right:0; bottom:0; width:1px; background:var(--line); }

  .row-expired { opacity:.5; }
  .dropzone-active { border-color: var(--brand) !important; background: color-mix(in srgb, var(--brand) 10%, var(--base)) !important; }
</style>
@endpush

@section('content')
<div class="space-y-5">

  <!-- Header Actions -->
  <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
    <div class="inline-flex items-center gap-2.5 px-3.5 h-9 rounded-lg bg-[var(--surface)] border border-[var(--line)] w-fit">
      <span class="relative w-1.5 h-1.5 rounded-full bg-[var(--up)] text-[var(--up)] pulse"></span>
      <span class="text-[11px] font-medium text-[var(--up)]">Verified feeds · SMC, ICT, MSNR &amp; Gemini 4 Neon Vision</span>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <button type="button" id="toggleVisionPanel"
        class="h-9 inline-flex items-center justify-center gap-2 px-3.5 rounded-lg border border-[var(--brand)]/40 bg-[var(--brand)]/12 text-[var(--brand)] text-[12px] font-semibold hover:bg-[var(--brand)]/20 transition cursor-pointer">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
          <circle cx="8.5" cy="8.5" r="1.5"/>
          <polyline points="21 15 16 10 5 21"/>
        </svg>
        Upload Chart / News AI
        <span class="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-[var(--brand)] text-white">Neon</span>
      </button>

      <form method="POST" action="{{ route('signals.refresh') }}"
        class="m-0 flex flex-wrap items-center gap-2 js-loading-form"
        data-loading-title="Waiting..."
        data-loading-subtitle="Scanning Core Markets (SMC · ICT · MSNR) and refreshing daily news..."
        data-loading-symbol-prefix="Analyzing :symbol signals (SMC · ICT · MSNR). Please wait...">
        @csrf
        <select name="symbol" aria-label="Market to scan" class="h-9 px-3 rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[var(--text)] text-[12px] font-medium outline-none cursor-pointer focus:border-[var(--brand)]">
          <option value="ALL">Core Markets (XAU · BTC · EUR)</option>
          @foreach($markets ?? [] as $mkt)
            <option value="{{ $mkt->symbol }}" @selected(request('market') === $mkt->symbol)>{{ $mkt->symbol }} · {{ $mkt->name }}</option>
          @endforeach
        </select>
        <button type="submit" data-loading-text="Waiting..." class="h-9 inline-flex items-center justify-center gap-2 px-4 rounded-lg bg-[var(--brand)] text-white text-[12px] font-semibold hover:opacity-90 transition border-none cursor-pointer disabled:opacity-70 disabled:cursor-wait">
          <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 11-3-6.7"/><path d="M21 3v6h-6"/></svg>
          Refresh signals
        </button>
      </form>
    </div>
  </div>

  @if(session('success'))
      <div class="flex items-start gap-3 rounded-xl border border-[var(--up)]/25 bg-[var(--up)]/8 px-4 py-3.5">
          <svg class="w-4 h-4 text-[var(--up)] mt-0.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
          <p class="text-[13px] leading-relaxed text-[var(--up)] m-0">{{ session('success') }}</p>
      </div>
  @endif

  @if(session('warning'))
      <div class="flex items-start gap-3 rounded-xl border border-[var(--warn)]/25 bg-[var(--warn)]/8 px-4 py-3.5">
          <p class="text-[13px] leading-relaxed text-[var(--warn)] m-0">{{ session('warning') }}</p>
      </div>
  @endif

  @if($errors->any())
      <div class="rounded-xl border border-[var(--down)]/30 bg-[var(--down)]/10 px-4 py-3.5 space-y-1">
          @foreach($errors->all() as $error)
            <p class="text-[13px] leading-relaxed text-[var(--down)] m-0">{{ $error }}</p>
          @endforeach
      </div>
  @endif

  <!-- Gemini 4 Neon Chart / News / Universal Image Analyzer Panel -->
  <section id="visionUploadPanel" class="{{ $errors->any() ? '' : 'hidden' }} rounded-2xl border border-[var(--brand)]/35 bg-[var(--surface)] overflow-hidden shadow-lg">
    <div class="px-5 py-3.5 border-b border-[var(--line)] bg-[var(--base)]/50 flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2.5">
        <span class="w-7 h-7 rounded-lg bg-[var(--brand)]/15 text-[var(--brand)] grid place-items-center">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"/></svg>
        </span>
        <div>
          <h2 class="text-[14px] font-semibold text-[var(--text)] m-0">Upload Chart or Breaking News Screenshot · Gemini 4 Neon</h2>
          <p class="text-[11px] text-[var(--muted)] m-0">ទម្លាក់រូបភាព Chart, ព័ត៌មានធំៗ (NFP, CPI, FOMC) ឬរូបភាពគ្រប់ប្រភេទ — AI នឹងវិភាគប្រាប់ BUY/SELL ព្រមទាំងមូលហេតុចូល Entry ភ្លាមៗ</p>
        </div>
      </div>
      <span class="text-[10px] font-medium px-2 py-1 rounded-md border border-[var(--line)] bg-[var(--raised)] text-[var(--muted)]">Tip: Press <kbd class="num font-bold text-[var(--text)]">Ctrl+V</kbd> to paste screenshot</span>
    </div>

    <form method="POST" action="{{ route('signals.analyze-image') }}" enctype="multipart/form-data"
      class="p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 js-loading-form"
      data-loading-title="Waiting..."
      data-loading-subtitle="Gemini 4 Neon is analyzing your image and preparing Entry Signal & Reasoning...">
      @csrf

      <!-- Dropzone / Preview -->
      <div class="lg:col-span-7">
        <label id="visionDropzone" for="chartImageInput"
          class="relative flex flex-col items-center justify-center min-h-[190px] rounded-xl border-2 border-dashed border-[var(--line)] bg-[var(--base)]/60 hover:border-[var(--brand)]/60 transition cursor-pointer p-4 text-center overflow-hidden">
          <input id="chartImageInput" name="chart_image" type="file" accept="image/*" required class="sr-only">
          <div id="visionPlaceholder" class="space-y-2">
            <div class="mx-auto w-11 h-11 rounded-xl bg-[var(--brand)]/12 text-[var(--brand)] grid place-items-center">
              <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            </div>
            <p class="text-[13px] font-semibold text-[var(--text)] m-0">Click to choose, Drag &amp; Drop, or Paste (<span class="num text-[var(--brand)]">Ctrl+V</span>) any image</p>
            <p class="text-[11px] text-[var(--muted)] m-0">Supports Chart Screenshots (TradingView / MT5), NFP / Forex Factory News, or any image (PNG, JPG, WEBP, GIF, AVIF, HEIC · max 12MB)</p>
          </div>
          <div id="visionPreviewWrap" class="hidden w-full space-y-2">
            <img id="visionPreviewImg" src="" alt="Screenshot preview" class="max-h-52 mx-auto rounded-lg border border-[var(--line)] object-contain shadow">
            <div class="flex items-center justify-center gap-3 text-[11px] text-[var(--muted)]">
              <span id="visionFileMeta" class="num truncate max-w-xs"></span>
              <button type="button" id="visionClearBtn" class="text-[var(--down)] font-semibold bg-transparent border-none cursor-pointer hover:underline">Remove</button>
            </div>
          </div>
        </label>
      </div>

      <!-- Controls -->
      <div class="lg:col-span-5 flex flex-col justify-between gap-3">
        <div class="space-y-3">
          <div>
            <label for="visionSymbol" class="block text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)] mb-1.5">Target Market (Optional)</label>
            <select id="visionSymbol" name="symbol" class="w-full h-10 px-3 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[var(--text)] text-[12.5px] font-medium outline-none focus:border-[var(--brand)]">
              <option value="AUTO">Auto-detect from image (Default XAUUSD for USD news)</option>
              @foreach($markets ?? [] as $mkt)
                <option value="{{ $mkt->symbol }}" @selected(old('symbol', request('market')) === $mkt->symbol)>{{ $mkt->symbol }} · {{ $mkt->name }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label for="visionNote" class="block text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)] mb-1.5">Extra Question or Context (Optional)</label>
            <textarea id="visionNote" name="user_note" rows="3" maxlength="500"
              placeholder="ឧទាហរណ៍: NFP ទើបចេញ គួរ Buy ឬ Sell XAUUSD? ឬ សួរអំពីចំណុចចូល Order Block..."
              class="w-full px-3 py-2 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[var(--text)] text-[12.5px] outline-none focus:border-[var(--brand)] resize-none">{{ old('user_note') }}</textarea>
          </div>
        </div>
        <button type="submit" data-loading-text="Waiting..."
          class="w-full h-10 inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-[var(--brand)] text-white text-[13px] font-semibold hover:opacity-90 transition border-none cursor-pointer disabled:opacity-70 disabled:cursor-wait">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"/></svg>
          Analyze &amp; Drop Signal (Gemini 4 Neon)
        </button>
      </div>
    </form>
  </section>

  <!-- Active Gemini Vision Analysis Result Card -->
  @if(isset($activeAnalysis) && $activeAnalysis)
  @php
    $aDir = strtolower($activeAnalysis->direction ?? 'neutral');
    $aIsBuy = $aDir === 'buy';
    $aIsSell = $aDir === 'sell';
    $aBadgeClass = $aIsBuy
        ? 'text-[var(--up)] border-[var(--up)]/35 bg-[var(--up)]/12'
        : ($aIsSell ? 'text-[var(--down)] border-[var(--down)]/35 bg-[var(--down)]/12' : 'text-[var(--brand)] border-[var(--brand)]/35 bg-[var(--brand)]/12');
    $aPrec = $activeAnalysis->market ? $activeAnalysis->market->precision() : 2;
    $aTypeLabel = match($activeAnalysis->image_type) {
        'news' => 'MAJOR NEWS AI',
        'chart' => 'PRO CHART MARKUP',
        default => 'IMAGE AI',
    };
    $aAnnotations = $activeAnalysis->chart_annotations;
    $hasAnnotations = is_array($aAnnotations) && !empty($aAnnotations['plot_box']);
    $aBreakdown = is_array($activeAnalysis->analysis_breakdown) ? $activeAnalysis->analysis_breakdown : [];
    $entryStatus = strtoupper((string) ($aBreakdown['entry_status'] ?? ''));
    $statusLabel = match($entryStatus) {
        'WAIT_PULLBACK' => 'WAIT FOR KEY ENTRY PULLBACK',
        'READY_CONFIRM' => 'IN ENTRY ZONE · CONFIRM & ENTER',
        'NO_TRADE' => 'STAND ASIDE · NO CLEAN SETUP',
        default => null,
    };
    $statusTone = match($entryStatus) {
        'WAIT_PULLBACK' => 'text-[var(--warn)] border-[var(--warn)]/35 bg-[var(--warn)]/12',
        'READY_CONFIRM' => 'text-[var(--up)] border-[var(--up)]/35 bg-[var(--up)]/12',
        default => 'text-[var(--muted)] border-[var(--line)] bg-[var(--raised)]',
    };
  @endphp
  <section class="rounded-2xl border border-[var(--brand)]/35 bg-[var(--surface)] overflow-hidden shadow-xl">
    <div class="px-5 py-3.5 border-b border-[var(--line)] bg-[var(--base)]/50 flex flex-wrap items-center justify-between gap-2">
      <div class="flex flex-wrap items-center gap-2">
        <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-[var(--brand)] text-white">{{ $aTypeLabel }}</span>
        <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded border border-[var(--line)] bg-[var(--raised)] text-[var(--text)]">{{ strtoupper($activeAnalysis->model_used ?? 'GEMINI-4-NEON') }}</span>
        @if($activeAnalysis->detected_symbol)
          <span class="num text-[12px] font-bold text-[var(--text)]">{{ $activeAnalysis->detected_symbol }}</span>
        @endif
        @if($activeAnalysis->timeframe)
          <span class="num text-[10px] px-1.5 py-0.5 rounded bg-[var(--raised)] border border-[var(--line)] text-[var(--muted)]">{{ $activeAnalysis->timeframe }}</span>
        @endif
        <span class="text-[11px] text-[var(--muted)]">{{ $activeAnalysis->created_at?->diffForHumans() }}</span>
      </div>
      <div class="flex items-center gap-2">
        @if($activeAnalysis->signal)
          <span class="text-[10px] font-semibold px-2 py-0.5 rounded border border-[var(--up)]/30 bg-[var(--up)]/10 text-[var(--up)]">Signal Dropped #{{ $activeAnalysis->signal->id }}</span>
        @endif
        <form method="POST" action="{{ route('signals.analyses.destroy', $activeAnalysis) }}" class="m-0" onsubmit="return confirm('Delete this image analysis from history?')">
          @csrf
          @method('DELETE')
          <button type="submit" class="h-7 px-2.5 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11px] text-[var(--muted)] hover:text-[var(--down)] hover:border-[var(--down)]/40 transition cursor-pointer">Delete</button>
        </form>
      </div>
    </div>

    @if(!empty($aBreakdown['fallback_notice']))
    <div class="px-5 py-2.5 border-b border-[var(--line)] bg-[var(--brand)]/6 flex items-start gap-2.5">
      <svg class="w-4 h-4 text-[var(--brand)] mt-0.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <p class="text-[11.5px] leading-relaxed text-[var(--muted)] m-0">{{ $aBreakdown['fallback_notice'] }}</p>
    </div>
    @endif

    <div class="p-5 grid grid-cols-1 lg:grid-cols-12 gap-5">
      @if($activeAnalysis->image_url)
      <div class="lg:col-span-6 space-y-2.5 {{ $hasAnnotations ? 'js-chart-annotator' : '' }}" @if($hasAnnotations) data-annotations='@json($aAnnotations)' @endif>
        @if($hasAnnotations)
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl border border-[var(--line)] bg-[var(--base)]/70">
          <div class="flex items-center gap-1 p-0.5 rounded-lg bg-[var(--raised)] border border-[var(--line)]">
            <button type="button" data-mode="annotated" class="js-markup-mode h-6 px-2.5 rounded-md text-[10.5px] font-semibold bg-[var(--brand)] text-white border-none cursor-pointer transition">Annotated</button>
            <button type="button" data-mode="original" class="js-markup-mode h-6 px-2.5 rounded-md text-[10.5px] font-semibold text-[var(--muted)] bg-transparent border-none cursor-pointer transition">Original</button>
          </div>
          <div class="flex flex-wrap items-center gap-1">
            <button type="button" data-layer="zones" class="js-layer-toggle h-6 px-2 rounded border border-[var(--line)] bg-[var(--raised)] text-[10px] font-semibold text-[var(--text)] cursor-pointer transition" title="Toggle Order Block & FVG Zones">OB/FVG</button>
            <button type="button" data-layer="levels" class="js-layer-toggle h-6 px-2 rounded border border-[var(--line)] bg-[var(--raised)] text-[10px] font-semibold text-[var(--text)] cursor-pointer transition" title="Toggle BOS, CHoCH & Liquidity Levels">Levels</button>
            <button type="button" data-layer="trendlines" class="js-layer-toggle h-6 px-2 rounded border border-[var(--line)] bg-[var(--raised)] text-[10px] font-semibold text-[var(--text)] cursor-pointer transition" title="Toggle Trendlines">Trend</button>
            <button type="button" data-layer="plan" class="js-layer-toggle h-6 px-2 rounded border border-[var(--line)] bg-[var(--raised)] text-[10px] font-semibold text-[var(--text)] cursor-pointer transition" title="Toggle Entry, SL & TP1-3 Box">SL/TP</button>
            <button type="button" data-layer="path" class="js-layer-toggle h-6 px-2 rounded border border-[var(--line)] bg-[var(--raised)] text-[10px] font-semibold text-[var(--text)] cursor-pointer transition" title="Toggle Projected Price Path Arrow">Arrow</button>
          </div>
          <div class="flex items-center gap-1.5">
            <button type="button" class="js-zoom-annotated h-6 px-2.5 rounded-md border border-[var(--line)] bg-[var(--raised)] text-[10.5px] font-semibold text-[var(--text)] hover:border-[var(--brand)] cursor-pointer transition">Zoom</button>
            <button type="button" class="js-download-annotated h-6 px-2.5 rounded-md border border-[var(--brand)]/40 bg-[var(--brand)]/15 text-[10.5px] font-semibold text-[var(--brand)] hover:bg-[var(--brand)]/25 cursor-pointer transition">Download PNG</button>
          </div>
        </div>
        @endif

        <div class="relative rounded-xl overflow-hidden border border-[var(--line)] bg-[var(--base)] flex items-center justify-center">
          <div class="relative inline-block max-w-full">
            <img src="{{ $activeAnalysis->image_url }}" alt="Uploaded screenshot"
              class="{{ $hasAnnotations ? 'js-annotated-img js-zoom-annotated' : '' }} block max-w-full max-h-[540px] w-auto h-auto object-contain cursor-zoom-in"
              @if(!$hasAnnotations) onclick="openVisionLightbox('{{ e($activeAnalysis->image_url) }}')" @endif>
            @if($hasAnnotations)
              <canvas class="js-annotated-canvas absolute inset-0 w-full h-full pointer-events-none"></canvas>
            @endif
          </div>
        </div>

        <p class="text-[10.5px] text-center text-[var(--muted)] m-0">
          {{ $hasAnnotations ? 'Pro Analyst Markup · Click chart or Zoom for full screen · Download PNG to save marked chart' : 'Click image to enlarge' }}
        </p>

        @if($activeAnalysis->user_note)
          <div class="rounded-lg border border-[var(--line)] bg-[var(--base)]/60 px-3 py-2 text-[11.5px] text-[var(--muted)]">
            <span class="font-semibold text-[var(--text)]">Your note:</span> {{ $activeAnalysis->user_note }}
          </div>
        @endif
      </div>
      @endif

      <div class="{{ $activeAnalysis->image_url ? 'lg:col-span-6' : 'lg:col-span-12' }} space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-[14px] font-extrabold tracking-wide px-3 py-1 rounded-lg border {{ $aBadgeClass }}">
                {{ $aIsBuy ? 'BUY' : ($aIsSell ? 'SELL' : 'NEUTRAL / INFO') }}
              </span>
              <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-1 rounded-md border {{ $activeAnalysis->execution === 'limit' ? 'text-[var(--warn)] border-[var(--warn)]/30 bg-[var(--warn)]/10' : 'text-[var(--brand)] border-[var(--brand)]/30 bg-[var(--brand)]/10' }}">
                {{ strtoupper($activeAnalysis->execution ?? 'NOW') }}
              </span>
              @if(!empty($aBreakdown['market_bias']))
                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-1 rounded-md border border-[var(--line)] bg-[var(--raised)] text-[var(--muted)]">Bias: {{ $aBreakdown['market_bias'] }}</span>
              @endif
              <span class="num text-[12px] font-semibold text-[var(--muted)]">Confidence: <span class="text-[var(--text)]">{{ $activeAnalysis->confidence }}%</span></span>
            </div>
            @if($statusLabel)
              <span class="inline-flex items-center gap-1.5 text-[10.5px] font-bold tracking-wide px-2.5 py-1 rounded-md border {{ $statusTone }}">{{ $statusLabel }}</span>
            @endif
            <h3 class="text-[15px] font-bold text-[var(--text)] m-0 pt-0.5">{{ $activeAnalysis->headline }}</h3>
          </div>

          @if($activeAnalysis->entry && $activeAnalysis->stop_loss && $activeAnalysis->take_profit)
          <div class="flex items-center gap-1.5">
            @if($activeAnalysis->market_id)
              <a href="{{ route('journal.create', ['market_id' => $activeAnalysis->market_id, 'direction' => $aDir, 'strategy' => 'GEMINI', 'timeframe' => $activeAnalysis->timeframe ?? 'H1', 'entry' => $activeAnalysis->entry, 'stop_loss' => $activeAnalysis->stop_loss, 'take_profit' => $activeAnalysis->take_profit, 'setup_notes' => $activeAnalysis->entry_reason]) }}"
                class="inline-flex items-center h-8 px-3 rounded-lg border border-[var(--brand)]/35 bg-[var(--brand)]/12 text-[var(--brand)] text-[11.5px] font-semibold hover:bg-[var(--brand)]/20 transition no-underline">
                + Plan to Journal
              </a>
            @endif
            <button type="button" class="js-copy inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11.5px] font-semibold hover:border-[var(--brand)] transition cursor-pointer"
              data-text="{{ strtoupper($aDir) }} {{ $activeAnalysis->detected_symbol }} ({{ strtoupper($activeAnalysis->execution) }})\nEntry: {{ number_format($activeAnalysis->entry, $aPrec) }}\nSL: {{ number_format($activeAnalysis->stop_loss, $aPrec) }}\nTP1: {{ number_format($activeAnalysis->tp1 ?? $activeAnalysis->take_profit, $aPrec) }}\nTP2: {{ number_format($activeAnalysis->tp2 ?? $activeAnalysis->take_profit, $aPrec) }}\nTP3: {{ number_format($activeAnalysis->take_profit, $aPrec) }}">
              Copy Signal
            </button>
          </div>
          @endif
        </div>

        @if($activeAnalysis->entry && $activeAnalysis->stop_loss && $activeAnalysis->take_profit)
        <dl class="grid grid-cols-2 sm:grid-cols-3 gap-2 m-0">
          <div class="rounded-lg border border-[var(--brand)]/35 bg-[var(--brand)]/8 px-3 py-2">
            <dt class="text-[9.5px] uppercase tracking-wider text-[var(--brand)] font-semibold m-0">Key Entry</dt>
            <dd class="num text-[13.5px] font-bold text-[var(--text)] m-0 mt-0.5">{{ number_format($activeAnalysis->entry, $aPrec) }}</dd>
          </div>
          <div class="rounded-lg border border-[var(--down)]/30 bg-[var(--down)]/8 px-3 py-2">
            <dt class="text-[9.5px] uppercase tracking-wider text-[var(--down)] font-semibold m-0">Stop Loss</dt>
            <dd class="num text-[13.5px] font-bold text-[var(--down)] m-0 mt-0.5">{{ number_format($activeAnalysis->stop_loss, $aPrec) }}</dd>
          </div>
          <div class="rounded-lg border border-[var(--line)] bg-[var(--base)]/60 px-3 py-2">
            <dt class="text-[9.5px] uppercase tracking-wider text-[var(--muted)] m-0">Risk : Reward</dt>
            <dd class="num text-[13.5px] font-bold text-[var(--brand)] m-0 mt-0.5">1 : {{ number_format($activeAnalysis->risk_reward ?? 2.0, 1) }}</dd>
          </div>
          <div class="rounded-lg border border-[var(--line)] bg-[var(--base)]/60 px-3 py-2">
            <dt class="text-[9.5px] uppercase tracking-wider text-[var(--muted)] m-0">TP1</dt>
            <dd class="num text-[13px] font-semibold text-[var(--up)]/80 m-0 mt-0.5">{{ number_format($activeAnalysis->tp1 ?? $activeAnalysis->take_profit, $aPrec) }}</dd>
          </div>
          <div class="rounded-lg border border-[var(--line)] bg-[var(--base)]/60 px-3 py-2">
            <dt class="text-[9.5px] uppercase tracking-wider text-[var(--muted)] m-0">TP2</dt>
            <dd class="num text-[13px] font-semibold text-[var(--up)]/85 m-0 mt-0.5">{{ number_format($activeAnalysis->tp2 ?? $activeAnalysis->take_profit, $aPrec) }}</dd>
          </div>
          <div class="rounded-lg border border-[var(--up)]/30 bg-[var(--up)]/8 px-3 py-2">
            <dt class="text-[9.5px] uppercase tracking-wider text-[var(--up)] font-semibold m-0">TP3 (Full)</dt>
            <dd class="num text-[13px] font-bold text-[var(--up)] m-0 mt-0.5">{{ number_format($activeAnalysis->take_profit, $aPrec) }}</dd>
          </div>
        </dl>
        @endif

        <!-- Pre-Entry Confirmation Checklist -->
        @if(!empty($aBreakdown['entry_checklist']))
        <div class="rounded-xl border border-[var(--up)]/30 bg-[var(--up)]/8 px-4 py-3.5 space-y-2">
          <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-[var(--up)] m-0">Pre-Entry Checklist · លក្ខខណ្ឌត្រូវពិនិត្យមុនចូលផ្សារ</p>
          <ol class="m-0 pl-5 space-y-1.5 text-[12.5px] text-[var(--text)] leading-relaxed">
            @foreach($aBreakdown['entry_checklist'] as $step)
              <li>{{ $step }}</li>
            @endforeach
          </ol>
        </div>
        @endif

        <!-- Entry Reason Box -->
        <div class="rounded-xl border border-[var(--brand)]/25 bg-[var(--brand)]/8 px-4 py-3.5 space-y-1.5">
          <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-[var(--brand)] m-0">Entry Reason · មូលហេតុចូល Entry &amp; ការវិភាគ</p>
          <div class="text-[13px] leading-relaxed text-[var(--text)] whitespace-pre-line">{{ $activeAnalysis->entry_reason }}</div>
        </div>

        <!-- Structured Market Structure & Liquidity/Zones Breakdown -->
        @if(!empty($aBreakdown['market_structure']) || !empty($aBreakdown['liquidity_and_zones']))
        <div class="grid grid-cols-1 gap-2.5">
          @if(!empty($aBreakdown['market_structure']))
          <div class="rounded-xl border border-[var(--line)] bg-[var(--base)]/50 px-3.5 py-3 space-y-1">
            <p class="text-[10.5px] font-bold uppercase tracking-[0.12em] text-[var(--muted)] m-0">1. Market Structure &amp; Trend · រចនាសម្ព័ន្ធផ្សារ</p>
            <div class="text-[12.5px] leading-relaxed text-[var(--text)]/90 whitespace-pre-line">{{ $aBreakdown['market_structure'] }}</div>
          </div>
          @endif
          @if(!empty($aBreakdown['liquidity_and_zones']))
          <div class="rounded-xl border border-[var(--line)] bg-[var(--base)]/50 px-3.5 py-3 space-y-1">
            <p class="text-[10.5px] font-bold uppercase tracking-[0.12em] text-[var(--muted)] m-0">2. Liquidity, Order Block &amp; FVG · តំបន់សំខាន់ៗ</p>
            <div class="text-[12.5px] leading-relaxed text-[var(--text)]/90 whitespace-pre-line">{{ $aBreakdown['liquidity_and_zones'] }}</div>
          </div>
          @endif
        </div>
        @endif

        @if(!empty($activeAnalysis->key_observations))
        <div class="space-y-1.5">
          <p class="text-[10.5px] font-semibold uppercase tracking-[0.12em] text-[var(--muted)] m-0">Key Observations from Chart</p>
          <ul class="m-0 pl-5 space-y-1 text-[12.5px] text-[var(--muted)]">
            @foreach($activeAnalysis->key_observations as $obs)
              <li class="leading-relaxed">{{ $obs }}</li>
            @endforeach
          </ul>
        </div>
        @endif

        @if($activeAnalysis->risk_warning)
        <div class="rounded-lg border border-[var(--warn)]/30 bg-[var(--warn)]/8 px-3.5 py-2.5 text-[12px] text-[var(--warn)] leading-relaxed">
          <span class="font-bold">Risk / Invalidation:</span> {{ $activeAnalysis->risk_warning }}
        </div>
        @endif
      </div>
    </div>
  </section>
  @endif

  <!-- Recent Vision Analyses History Strip -->
  @if(isset($recentAnalyses) && $recentAnalyses->isNotEmpty())
  <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3 space-y-2.5">
    <div class="flex items-center justify-between">
      <span class="text-[10.5px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)]">Recent Gemini Vision Uploads (Saved in DB)</span>
      @if(isset($activeAnalysis) && $activeAnalysis)
        <a href="{{ route('signals.index') }}" class="text-[11px] text-[var(--muted)] hover:text-[var(--text)] no-underline">Hide preview</a>
      @endif
    </div>
    <div class="flex items-center gap-2 overflow-x-auto thin-scroll pb-1">
      @foreach($recentAnalyses as $item)
        @php
          $isSelected = isset($activeAnalysis) && $activeAnalysis && $activeAnalysis->id === $item->id;
          $dirTone = $item->direction === 'buy' ? 'text-[var(--up)]' : ($item->direction === 'sell' ? 'text-[var(--down)]' : 'text-[var(--brand)]');
        @endphp
        <a href="{{ route('signals.index', ['analysis' => $item->id]) }}"
          class="shrink-0 flex items-center gap-2.5 px-3 py-2 rounded-lg border transition no-underline {{ $isSelected ? 'border-[var(--brand)] bg-[var(--brand)]/12' : 'border-[var(--line)] bg-[var(--raised)]/60 hover:border-[var(--brand)]/40' }}">
          @if($item->image_url)
            <img src="{{ $item->image_url }}" alt="" class="w-8 h-8 rounded object-cover border border-[var(--line)] shrink-0">
          @endif
          <div class="min-w-0">
            <div class="flex items-center gap-1.5">
              <span class="text-[11px] font-bold {{ $dirTone }}">{{ strtoupper($item->direction) }}</span>
              <span class="num text-[11px] font-semibold text-[var(--text)]">{{ $item->detected_symbol ?? strtoupper($item->image_type) }}</span>
              <span class="text-[9.5px] uppercase px-1 rounded bg-[var(--base)] text-[var(--muted)]">{{ $item->image_type }}</span>
            </div>
            <p class="text-[10.5px] text-[var(--muted)] truncate max-w-[180px] m-0">{{ $item->headline }}</p>
          </div>
        </a>
      @endforeach
    </div>
  </div>
  @endif

  @php
    $items = $signals->items();
    $totalShown = count($items);
    $totalSignals = $signals->total();
    $buyCount = collect($items)->where('direction', 'buy')->count();
    $sellCount = collect($items)->where('direction', 'sell')->count();
    $buyPct = $totalShown > 0 ? ($buyCount / $totalShown) * 100 : 0;
    $sellPct = $totalShown > 0 ? ($sellCount / $totalShown) * 100 : 0;
    $avgConf = $totalShown > 0 ? collect($items)->avg('confidence') : 0;
    $avgRR = $totalShown > 0 ? collect($items)->avg('risk_reward') : 0;
  @endphp

  <!-- Stats Grid -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3.5">
      <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)] mb-2 m-0">Signals shown</p>
      <p class="num text-[22px] font-bold leading-none m-0 mt-2">{{ $totalShown }} <span class="text-[11px] font-medium text-[var(--muted)]">of {{ $totalSignals }}</span></p>
    </div>
    <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3.5">
      <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)] mb-2 m-0">Buy / Sell</p>
      <div class="flex items-baseline gap-1.5 mb-2 mt-2">
        <span class="num text-[22px] font-bold leading-none text-[var(--up)]">{{ $buyCount }}</span>
        <span class="text-[var(--muted)] text-[13px]">/</span>
        <span class="num text-[22px] font-bold leading-none text-[var(--down)]">{{ $sellCount }}</span>
      </div>
      <div class="flex h-1 rounded-full overflow-hidden bg-[var(--raised)]">
        <div class="bg-[var(--up)]" style="width:{{ $buyPct }}%"></div><div class="bg-[var(--down)]" style="width:{{ $sellPct }}%"></div>
      </div>
    </div>
    <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3.5">
      <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)] mb-2 m-0">Avg confidence</p>
      <p class="num text-[22px] font-bold leading-none mb-2 mt-2">{{ number_format($avgConf, 0) }}%</p>
      <div class="h-1 rounded-full bg-[var(--raised)] overflow-hidden"><div class="h-full bg-[var(--brand)] rounded-full" style="width:{{ $avgConf }}%"></div></div>
    </div>
    <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3.5">
      <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)] mb-2 m-0">Avg risk : reward</p>
      <p class="num text-[22px] font-bold leading-none m-0 mt-2">1 : {{ number_format($avgRR, 1) }}</p>
    </div>
  </div>

  <!-- Filters -->
  <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3 flex flex-wrap items-center gap-x-6 gap-y-3">
    <div class="flex items-center gap-2">
      <span class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)]">Side</span>
      <div class="flex items-center gap-1 p-1 rounded-lg bg-[var(--raised)] border border-[var(--line)]">
        <a href="{{ route('signals.index') }}" class="h-7 px-3 grid place-items-center rounded-md text-[11px] font-semibold no-underline transition {{ !request('direction') ? 'bg-[var(--text)] text-[var(--base)]' : 'text-[var(--muted)] hover:text-[var(--text)]' }}">All</a>
        <a href="{{ route('signals.index', ['direction' => 'buy'] + request()->except('direction')) }}" class="h-7 px-3 grid place-items-center rounded-md text-[11px] font-semibold no-underline transition {{ request('direction') === 'buy' ? 'bg-[var(--text)] text-[var(--base)]' : 'text-[var(--muted)] hover:text-[var(--up)]' }}">Buy</a>
        <a href="{{ route('signals.index', ['direction' => 'sell'] + request()->except('direction')) }}" class="h-7 px-3 grid place-items-center rounded-md text-[11px] font-semibold no-underline transition {{ request('direction') === 'sell' ? 'bg-[var(--text)] text-[var(--base)]' : 'text-[var(--muted)] hover:text-[var(--down)]' }}">Sell</a>
      </div>
    </div>

    <div class="flex items-center gap-2">
      <span class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)]">Strategy</span>
      <div class="flex flex-wrap items-center gap-1.5">
        @foreach(['SMC', 'ICT', 'MSNR', 'GEMINI'] as $strat)
        <a href="{{ route('signals.index', ['strategy' => $strat] + request()->except('strategy')) }}" class="h-7 px-3 inline-flex items-center rounded-full text-[11px] font-medium no-underline transition {{ request('strategy') === $strat ? 'border border-[var(--brand)] bg-[var(--brand)] text-white' : 'border border-[var(--line)] bg-[var(--raised)] text-[var(--muted)] hover:text-[var(--text)] hover:border-[var(--brand)]/40' }}">{{ $strat }}</a>
        @endforeach
      </div>
    </div>

    <div class="flex items-center gap-2">
      <span class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)]">Market</span>
      <select onchange="location.href=this.value" class="h-7 px-2.5 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11px] font-medium text-[var(--text)] outline-none cursor-pointer">
        <option value="{{ route('signals.index', request()->except('market')) }}">All markets</option>
        @foreach($markets ?? [] as $mkt)
          <option value="{{ route('signals.index', ['market' => $mkt->symbol] + request()->except('market')) }}" @selected(request('market') === $mkt->symbol)>{{ $mkt->symbol }}</option>
        @endforeach
      </select>
    </div>

    <div class="flex items-center gap-2">
      <span class="text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--muted)]">Status</span>
      <a href="{{ route('signals.index', ['status' => 'expired'] + request()->except('status')) }}" class="h-7 px-3 inline-flex items-center rounded-full text-[11px] font-medium no-underline transition {{ request('status') === 'expired' ? 'border border-[var(--text)] bg-[var(--text)] text-[var(--base)]' : 'border border-[var(--line)] bg-[var(--raised)] text-[var(--muted)] hover:text-[var(--text)]' }}">Expired</a>
    </div>

    <a href="{{ route('signals.index') }}" class="ml-auto inline-flex items-center gap-1.5 text-[11px] font-medium text-[var(--muted)] hover:text-[var(--down)] no-underline transition">
      <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
      Clear filters
    </a>
  </div>

  <!-- Desktop Table -->
  <div class="hidden md:block rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden">
    <div class="overflow-x-auto thin-scroll max-h-[70vh]">
      <table class="sig-table w-full text-[13px] min-w-[1080px] border-collapse m-0">
        <thead>
          <tr class="text-[10px] uppercase tracking-[0.12em] text-[var(--muted)]">
            <th class="col-sticky text-left font-semibold px-5 py-3 border-none">Market</th>
            <th class="text-left font-semibold px-3 py-3 border-none">Strategy</th>
            <th class="text-left font-semibold px-3 py-3 border-none">Side</th>
            <th class="text-right font-semibold px-3 py-3 border-none">Entry</th>
            <th class="text-right font-semibold px-3 py-3 border-none">Stop loss</th>
            <th class="text-right font-semibold px-3 py-3 border-none">Targets</th>
            <th class="text-right font-semibold px-3 py-3 border-none">R:R</th>
            <th class="text-right font-semibold px-3 py-3 border-none">Confidence</th>
            <th class="text-left font-semibold px-3 py-3 border-none">Feed / Expiry</th>
            <th class="text-right font-semibold px-5 py-3 border-none">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--line)]">
          @forelse ($signals as $i => $signal)
          @php
            $buy = $signal->direction === 'buy';
            $expired = optional($signal->expires_at)->isPast();
            $isGemini = strtoupper((string) $signal->strategy) === 'GEMINI';
            $isLimit = str_contains((string) $signal->note, '[LIMIT') || ($buy ? $signal->entry < ($signal->feed_price ?? $signal->entry) : $signal->entry > ($signal->feed_price ?? $signal->entry));
            $feedClass = $signal->data_status === 'ai_vision'
                ? 'text-[var(--brand)] border-[var(--brand)]/30 bg-[var(--brand)]/10'
                : ($signal->data_status === 'live' ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--warn)] border-[var(--warn)]/25 bg-[var(--warn)]/10');
            $feedLabel = $signal->data_status === 'ai_vision'
                ? 'AI VISION · ' . strtoupper($signal->data_source ?? 'GEMINI')
                : strtoupper($signal->data_status ?? 'unknown') . (($signal->data_source ?? '') === 'yahoo' ? '' : ' · ' . strtoupper($signal->data_source ?? 'unknown'));
          @endphp
          <tr class="hover:bg-[var(--raised)]/50 transition-colors {{ $expired ? 'row-expired' : '' }}">
            <td class="col-sticky px-5 py-3.5 border-none">
              <a href="{{ route('markets.show', $signal->market) }}" class="block no-underline text-inherit group m-0">
                <span class="block font-semibold text-[13px] group-hover:text-[var(--brand)] transition m-0">{{ $signal->market->symbol }}</span>
                <span class="num block text-[10px] text-[var(--muted)] mt-0.5 m-0">{{ $signal->timeframe }}</span>
              </a>
            </td>
            <td class="px-3 py-3.5 whitespace-nowrap border-none">
              <span class="text-[11px] font-semibold px-2 py-0.5 rounded border {{ $isGemini ? 'border-[var(--brand)]/40 bg-[var(--brand)]/15 text-[var(--brand)]' : 'border-[var(--brand)]/25 bg-[var(--brand)]/10 text-[var(--brand)]' }}">{{ $signal->strategy }}</span>
              @if($signal->is_primary) <span class="text-[11px] px-1 py-0.5 rounded border border-[var(--warn)]/25 bg-[var(--warn)]/10 text-[var(--warn)] ml-1" title="Primary trade plan for this market">★</span> @endif
            </td>
            <td class="px-3 py-3.5 border-none whitespace-nowrap">
              <span class="text-[11px] font-bold px-2 py-0.5 rounded border {{ $buy ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10' }}">{{ strtoupper($signal->direction) }}</span>
              <span class="text-[9px] font-bold px-1.5 py-0.5 rounded border ml-1 {{ $isLimit ? 'text-[var(--warn)] border-[var(--warn)]/30 bg-[var(--warn)]/10' : 'text-[var(--brand)] border-[var(--brand)]/30 bg-[var(--brand)]/10' }}">{{ $isLimit ? 'LIMIT' : 'NOW' }}</span>
            </td>
            <td class="num px-3 py-3.5 text-right font-semibold border-none">{{ number_format($signal->entry, $signal->market->precision()) }}</td>
            <td class="num px-3 py-3.5 text-right text-[var(--down)] border-none">{{ number_format($signal->stop_loss, $signal->market->precision()) }}</td>
            <td class="px-3 py-3.5 text-right border-none">
              <div class="num inline-grid grid-cols-[auto_auto] gap-x-2 gap-y-0.5 text-[11px] text-right m-0">
                <span class="text-[var(--muted)] text-left m-0">TP1</span><span class="text-[var(--up)]/70 m-0">{{ number_format($signal->tp1, $signal->market->precision()) }}</span>
                <span class="text-[var(--muted)] text-left m-0">TP2</span><span class="text-[var(--up)]/70 m-0">{{ number_format($signal->tp2, $signal->market->precision()) }}</span>
                <span class="text-[var(--muted)] text-left m-0">TP3</span><span class="text-[var(--up)] font-semibold m-0">{{ number_format($signal->take_profit, $signal->market->precision()) }}</span>
              </div>
            </td>
            <td class="num px-3 py-3.5 text-right font-semibold border-none">{{ number_format($signal->risk_reward, 1) }}</td>
            <td class="px-3 py-3.5 border-none">
              <div class="flex items-center justify-end gap-2 m-0">
                <span class="w-12 h-1 rounded-full bg-[var(--raised)] overflow-hidden"><span class="block h-full rounded-full {{ $buy ? 'bg-[var(--up)]' : 'bg-[var(--down)]' }}" style="width:{{ $signal->confidence }}%"></span></span>
                <span class="num text-[11px] font-semibold w-8 text-right">{{ $signal->confidence }}%</span>
              </div>
            </td>
            <td class="px-3 py-3.5 whitespace-nowrap border-none">
              <span class="block text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded border w-fit m-0 {{ $feedClass }}">{{ $feedLabel }}</span>
              <span class="block text-[10px] text-[var(--muted)] mt-1 m-0">{{ $expired ? 'Expired' : (optional($signal->expires_at)?->diffForHumans() ?? '—') }}</span>
            </td>
            <td class="px-5 py-3.5 border-none">
              <div class="flex items-center justify-end gap-1.5 m-0">
                <a href="{{ route('journal.create', ['market_id' => $signal->market_id, 'direction' => $signal->direction, 'strategy' => $signal->strategy, 'timeframe' => $signal->timeframe, 'entry' => $signal->entry, 'stop_loss' => $signal->stop_loss, 'take_profit' => $signal->take_profit, 'setup_notes' => $signal->note]) }}"
                  class="inline-flex items-center justify-center gap-1 h-7 px-2.5 rounded-lg border border-[var(--brand)]/30 bg-[var(--brand)]/10 text-[var(--brand)] text-[11px] font-semibold hover:bg-[var(--brand)]/20 transition whitespace-nowrap no-underline"
                  title="Log this signal into your Trading Journal">
                  + Plan
                </a>
                <button type="button" class="js-copy inline-flex items-center justify-center gap-1.5 h-7 px-2.5 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11px] font-semibold hover:border-[var(--brand)] transition whitespace-nowrap cursor-pointer" data-text="{{ $signal->direction === 'buy' ? 'BUY' : 'SELL' }} {{ $signal->market->symbol }} \nEntry: {{ number_format($signal->entry, $signal->market->precision()) }} \nSL: {{ number_format($signal->stop_loss, $signal->market->precision()) }} \nTP1: {{ number_format($signal->tp1, $signal->market->precision()) }} \nTP2: {{ number_format($signal->tp2, $signal->market->precision()) }} \nTP3: {{ number_format($signal->take_profit, $signal->market->precision()) }}">
                  <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>
                  Copy
                </button>
                <button type="button" class="js-reason w-7 h-7 grid place-items-center rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[var(--muted)] hover:text-[var(--text)] transition cursor-pointer {{ $isGemini ? 'rotate-180' : '' }}" data-target="reason-d-{{ $i }}" aria-label="Show reasoning">
                  <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
                </button>
              </div>
            </td>
          </tr>
          <tr id="reason-d-{{ $i }}" class="{{ $isGemini ? '' : 'hidden' }} bg-[var(--base)]/40 border-none">
            <td colspan="10" class="px-5 py-3 border-none">
                <p class="text-[12px] leading-relaxed text-[var(--muted)] max-w-4xl m-0 whitespace-pre-line"><span class="font-semibold text-[var(--text)]">Entry Reason · </span>{{ $signal->note }}</p>
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="10" class="px-5 py-6 text-center text-[var(--muted)] border-none">No signals found — click <span class="font-semibold text-[var(--text)]">Refresh signals</span> or <span class="font-semibold text-[var(--brand)]">Upload Chart / News AI</span> above.</td>
          </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <!-- Mobile Cards -->
  <div class="md:hidden space-y-3">
    @foreach ($signals as $i => $signal)
    @php
        $buy = $signal->direction === 'buy';
        $expired = optional($signal->expires_at)->isPast();
        $isLimit = str_contains((string) $signal->note, '[LIMIT') || ($buy ? $signal->entry < ($signal->feed_price ?? $signal->entry) : $signal->entry > ($signal->feed_price ?? $signal->entry));
        $feedClass = $signal->data_status === 'ai_vision'
            ? 'text-[var(--brand)] border-[var(--brand)]/30 bg-[var(--brand)]/10'
            : ($signal->data_status === 'live' ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--warn)] border-[var(--warn)]/25 bg-[var(--warn)]/10');
        $feedLabel = $signal->data_status === 'ai_vision'
            ? 'AI VISION · ' . strtoupper($signal->data_source ?? 'GEMINI')
            : strtoupper($signal->data_status ?? 'unknown') . (($signal->data_source ?? '') === 'yahoo' ? '' : ' · ' . strtoupper($signal->data_source ?? 'unknown'));
    @endphp
    <article class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-4 {{ $expired ? 'row-expired' : '' }}">
      <div class="flex items-start justify-between gap-3 mb-3">
        <div>
          <div class="flex items-center gap-2 m-0">
            <span class="font-semibold text-[14px]">{{ $signal->market->symbol }}</span>
            <span class="num text-[10px] px-1.5 rounded bg-[var(--raised)] border border-[var(--line)] text-[var(--muted)]">{{ $signal->timeframe }}</span>
            @if($signal->is_primary) <span class="text-[11px] text-[var(--warn)]">★</span> @endif
          </div>
          <span class="text-[11px] px-2 py-0.5 mt-1.5 inline-block rounded border border-[var(--brand)]/25 bg-[var(--brand)]/10 text-[var(--brand)]">{{ $signal->strategy }}</span>
        </div>
        <div class="flex items-center gap-1.5">
          <span class="text-[9px] font-bold px-1.5 py-1 rounded border {{ $isLimit ? 'text-[var(--warn)] border-[var(--warn)]/30 bg-[var(--warn)]/10' : 'text-[var(--brand)] border-[var(--brand)]/30 bg-[var(--brand)]/10' }}">{{ $isLimit ? 'LIMIT' : 'NOW' }}</span>
          <span class="text-[11px] font-bold px-2 py-1 rounded border {{ $buy ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10' }}">{{ strtoupper($signal->direction) }}</span>
        </div>
      </div>
      <dl class="grid grid-cols-2 gap-px rounded-lg overflow-hidden bg-[var(--line)] border border-[var(--line)] text-[12px] mb-3 m-0">
        <div class="bg-[var(--surface)] px-3 py-2"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-0.5 m-0">Entry</dt><dd class="num font-semibold m-0">{{ number_format($signal->entry, $signal->market->precision()) }}</dd></div>
        <div class="bg-[var(--surface)] px-3 py-2"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-0.5 m-0">Stop loss</dt><dd class="num font-semibold text-[var(--down)] m-0">{{ number_format($signal->stop_loss, $signal->market->precision()) }}</dd></div>
        <div class="bg-[var(--surface)] px-3 py-2"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-0.5 m-0">Targets</dt><dd class="num text-[11px] text-[var(--up)] m-0">{{ number_format($signal->tp1, $signal->market->precision()) }} · {{ number_format($signal->tp2, $signal->market->precision()) }} · <span class="font-semibold">{{ number_format($signal->take_profit, $signal->market->precision()) }}</span></dd></div>
        <div class="bg-[var(--surface)] px-3 py-2"><dt class="text-[10px] uppercase tracking-wider text-[var(--muted)] mb-0.5 m-0">R:R</dt><dd class="num font-semibold m-0">{{ number_format($signal->risk_reward, 1) }}</dd></div>
      </dl>
      <div class="flex items-center gap-2 mb-3">
        <span class="w-full h-1 rounded-full bg-[var(--raised)] overflow-hidden"><span class="block h-full rounded-full {{ $buy ? 'bg-[var(--up)]' : 'bg-[var(--down)]' }}" style="width:{{ $signal->confidence }}%"></span></span>
        <span class="num text-[11px] font-semibold shrink-0">{{ $signal->confidence }}%</span>
      </div>
      <p class="text-[12px] leading-relaxed text-[var(--muted)] mb-3 m-0 whitespace-pre-line">{{ $signal->note }}</p>
      <div class="flex items-center justify-between gap-2 m-0">
        <div class="flex items-center gap-2">
          <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded border {{ $feedClass }}">{{ $feedLabel }}</span>
          <span class="text-[10px] text-[var(--muted)]">{{ $expired ? 'Expired' : (optional($signal->expires_at)?->diffForHumans() ?? '—') }}</span>
        </div>
        <div class="flex items-center gap-1.5">
          <a href="{{ route('journal.create', ['market_id' => $signal->market_id, 'direction' => $signal->direction, 'strategy' => $signal->strategy, 'timeframe' => $signal->timeframe, 'entry' => $signal->entry, 'stop_loss' => $signal->stop_loss, 'take_profit' => $signal->take_profit, 'setup_notes' => $signal->note]) }}"
            class="inline-flex items-center h-8 px-2.5 rounded-lg border border-[var(--brand)]/30 bg-[var(--brand)]/10 text-[var(--brand)] text-[11px] font-semibold no-underline">
            + Plan
          </a>
          <button type="button" class="js-copy inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11px] font-semibold hover:border-[var(--brand)] transition cursor-pointer" data-text="{{ $signal->direction === 'buy' ? 'BUY' : 'SELL' }} {{ $signal->market->symbol }} \nEntry: {{ number_format($signal->entry, $signal->market->precision()) }} \nSL: {{ number_format($signal->stop_loss, $signal->market->precision()) }} \nTP1: {{ number_format($signal->tp1, $signal->market->precision()) }} \nTP2: {{ number_format($signal->tp2, $signal->market->precision()) }} \nTP3: {{ number_format($signal->take_profit, $signal->market->precision()) }}">
            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>
            Copy
          </button>
        </div>
      </div>
    </article>
    @endforeach
  </div>

  <!-- Pagination -->
  @if($signals->hasPages())
  <div class="flex items-center justify-between gap-4 px-4 py-3 rounded-xl border border-[var(--line)] bg-[var(--surface)] text-[12px]">
    @if ($signals->onFirstPage())
        <span class="inline-flex items-center justify-center gap-2 px-3 py-1.5 rounded-lg bg-[var(--base)] text-[var(--muted)] cursor-not-allowed">
          <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
          Previous
        </span>
    @else
        <a href="{{ $signals->previousPageUrl() }}" class="inline-flex items-center justify-center gap-2 px-3 py-1.5 rounded-lg bg-[var(--raised)] text-[var(--text)] no-underline hover:bg-[var(--line)] transition">
          <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
          Previous
        </a>
    @endif

    <span class="text-[var(--muted)]">Page <span class="num font-semibold text-[var(--text)]">{{ $signals->currentPage() }}</span> of <span class="num">{{ $signals->lastPage() }}</span></span>

    @if ($signals->hasMorePages())
        <a href="{{ $signals->nextPageUrl() }}" class="inline-flex items-center justify-center gap-2 px-3 py-1.5 rounded-lg bg-[var(--raised)] text-[var(--text)] no-underline hover:bg-[var(--line)] transition">
          Next
          <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
        </a>
    @else
        <span class="inline-flex items-center justify-center gap-2 px-3 py-1.5 rounded-lg bg-[var(--base)] text-[var(--muted)] cursor-not-allowed">
          Next
          <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
        </span>
    @endif
  </div>
  @endif

</div>

<!-- Lightbox Modal for Uploaded & Annotated Screenshots -->
<div id="visionLightbox" onclick="closeVisionLightbox()" class="hidden fixed inset-0 z-[110] bg-black/90 backdrop-blur-sm items-center justify-center p-4 cursor-zoom-out">
  <div class="relative inline-block max-w-[95vw] max-h-[92vh]" onclick="event.stopPropagation()">
    <img id="visionLightboxImg" src="" alt="Full annotated screenshot" class="block max-w-[95vw] max-h-[90vh] rounded-xl border border-white/15 shadow-2xl object-contain">
    <canvas id="visionLightboxCanvas" class="hidden absolute inset-0 w-full h-full pointer-events-none rounded-xl"></canvas>
    <button type="button" onclick="closeVisionLightbox()" aria-label="Close zoom"
      class="absolute -top-3 -right-3 w-8 h-8 rounded-full bg-black/80 text-white border border-white/25 grid place-items-center cursor-pointer hover:bg-black">✕</button>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/chart-annotator.js') }}?v=1"></script>
<script>
document.querySelectorAll('.js-copy').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var text = (btn.dataset.text || '').replace(/\\n/g, '\n');
    var done = function () {
      var original = btn.innerHTML;
      btn.innerHTML = '<svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg> Copied';
      btn.style.color = 'var(--up)';
      btn.style.borderColor = 'var(--up)';
      setTimeout(function () { btn.innerHTML = original; btn.style.color = ''; btn.style.borderColor = ''; }, 1600);
    };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); }
    else {
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      document.body.removeChild(ta);
    }
  });
});

document.querySelectorAll('.js-reason').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var row = document.getElementById(btn.dataset.target);
    if (!row) return;
    row.classList.toggle('hidden');
    btn.classList.toggle('rotate-180');
  });
});

// ---------- Gemini 4 Neon Upload, Drag & Drop, and Ctrl+V Clipboard Paste ----------
(function () {
  const panel = document.getElementById('visionUploadPanel');
  const toggleBtn = document.getElementById('toggleVisionPanel');
  const dropzone = document.getElementById('visionDropzone');
  const input = document.getElementById('chartImageInput');
  const placeholder = document.getElementById('visionPlaceholder');
  const previewWrap = document.getElementById('visionPreviewWrap');
  const previewImg = document.getElementById('visionPreviewImg');
  const fileMeta = document.getElementById('visionFileMeta');
  const clearBtn = document.getElementById('visionClearBtn');

  function openPanel() {
    if (panel) panel.classList.remove('hidden');
  }

  toggleBtn?.addEventListener('click', function () {
    if (!panel) return;
    panel.classList.toggle('hidden');
    if (!panel.classList.contains('hidden')) {
      panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  });

  function showPreview(file) {
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function (ev) {
      if (previewImg) previewImg.src = ev.target.result;
      if (fileMeta) {
        const kb = Math.max(1, Math.round(file.size / 1024));
        fileMeta.textContent = (file.name || 'pasted-screenshot.png') + ' · ' + kb + ' KB';
      }
      placeholder?.classList.add('hidden');
      previewWrap?.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
  }

  function assignFile(file) {
    if (!file || !input) return;
    try {
      const dt = new DataTransfer();
      dt.items.add(file);
      input.files = dt.files;
    } catch (e) {}
    openPanel();
    showPreview(file);
  }

  input?.addEventListener('change', function () {
    if (input.files && input.files[0]) {
      showPreview(input.files[0]);
    }
  });

  clearBtn?.addEventListener('click', function (e) {
    e.preventDefault();
    e.stopPropagation();
    if (input) input.value = '';
    if (previewImg) previewImg.src = '';
    previewWrap?.classList.add('hidden');
    placeholder?.classList.remove('hidden');
  });

  if (dropzone) {
    ['dragenter', 'dragover'].forEach(function (evName) {
      dropzone.addEventListener(evName, function (e) {
        e.preventDefault();
        e.stopPropagation();
        dropzone.classList.add('dropzone-active');
      });
    });
    ['dragleave', 'drop'].forEach(function (evName) {
      dropzone.addEventListener(evName, function (e) {
        e.preventDefault();
        e.stopPropagation();
        dropzone.classList.remove('dropzone-active');
      });
    });
    dropzone.addEventListener('drop', function (e) {
      const files = e.dataTransfer?.files;
      if (files && files[0]) {
        assignFile(files[0]);
      }
    });
  }

  // Global Ctrl+V screenshot paste anywhere on Signals page
  document.addEventListener('paste', function (e) {
    const items = e.clipboardData?.items;
    if (!items) return;
    for (let i = 0; i < items.length; i++) {
      if (items[i].type && items[i].type.indexOf('image/') === 0) {
        const blob = items[i].getAsFile();
        if (blob) {
          const ext = (blob.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
          const file = new File([blob], 'screenshot-' + Date.now() + '.' + ext, { type: blob.type });
          assignFile(file);
          panel?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          break;
        }
      }
    }
  });
})();

function openVisionLightbox(src, ann, layers) {
  const modal = document.getElementById('visionLightbox');
  const img = document.getElementById('visionLightboxImg');
  const canvas = document.getElementById('visionLightboxCanvas');
  if (!modal || !img) return;

  const paintLightbox = function () {
    if (!canvas) return;
    if (ann && window.SdachKoFXAnnotator) {
      canvas.classList.remove('hidden');
      window.SdachKoFXAnnotator.renderToCanvas(img, canvas, ann, layers);
    } else {
      canvas.classList.add('hidden');
    }
  };

  img.onload = paintLightbox;
  img.src = src;
  modal.classList.remove('hidden');
  modal.classList.add('flex');
  if (img.complete && img.naturalWidth > 0) {
    requestAnimationFrame(paintLightbox);
  }
}
function closeVisionLightbox() {
  const modal = document.getElementById('visionLightbox');
  const canvas = document.getElementById('visionLightboxCanvas');
  if (!modal) return;
  modal.classList.add('hidden');
  modal.classList.remove('flex');
  if (canvas) canvas.classList.add('hidden');
}
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') closeVisionLightbox();
});
</script>
@endpush
