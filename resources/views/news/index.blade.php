@extends('layouts.app')

@section('title', 'News')
@section('subtitle', 'Forex Factory economic calendar & daily XAUUSD market headlines')

@section('content')
<div class="space-y-6">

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

    <!-- Filters, Refresh News and Translate Button -->
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('news.index') }}" class="px-3 py-1.5 rounded-full text-[11px] font-medium border no-underline transition {{ !request('sentiment') && !request('impact') && !request('symbol') && !request('source') ? 'bg-[var(--text)] text-[var(--base)] border-[var(--text)]' : 'bg-[var(--surface)] text-[var(--text)] border-[var(--line)] hover:bg-[var(--raised)]' }}">All</a>
            <a href="{{ route('news.index', ['source' => 'Forex Factory']) }}" class="px-3 py-1.5 rounded-full text-[11px] font-semibold border no-underline transition {{ request('source') === 'Forex Factory' ? 'bg-[var(--brand)] text-white border-[var(--brand)]' : 'bg-[var(--surface)] text-[var(--brand)] border-[var(--brand)]/30 hover:bg-[var(--brand)]/10' }}">Forex Factory</a>
            <a href="{{ route('news.index', ['symbol' => 'XAUUSD']) }}" class="px-3 py-1.5 rounded-full text-[11px] font-semibold border no-underline transition {{ request('symbol') === 'XAUUSD' ? 'bg-[var(--brand)] text-white border-[var(--brand)]' : 'bg-[var(--surface)] text-[var(--brand)] border-[var(--brand)]/30 hover:bg-[var(--brand)]/10' }}">XAUUSD (Gold)</a>
            <a href="{{ route('news.index', ['sentiment' => 'bullish']) }}" class="px-3 py-1.5 rounded-full text-[11px] font-medium border no-underline transition {{ request('sentiment') === 'bullish' ? 'bg-[var(--up)] text-white border-[var(--up)]' : 'bg-[var(--surface)] text-[var(--text)] border-[var(--line)] hover:bg-[var(--raised)]' }}">Bullish</a>
            <a href="{{ route('news.index', ['sentiment' => 'bearish']) }}" class="px-3 py-1.5 rounded-full text-[11px] font-medium border no-underline transition {{ request('sentiment') === 'bearish' ? 'bg-[var(--down)] text-white border-[var(--down)]' : 'bg-[var(--surface)] text-[var(--text)] border-[var(--line)] hover:bg-[var(--raised)]' }}">Bearish</a>
            <a href="{{ route('news.index', ['sentiment' => 'neutral']) }}" class="px-3 py-1.5 rounded-full text-[11px] font-medium border no-underline transition {{ request('sentiment') === 'neutral' ? 'bg-[var(--raised)] text-[var(--text)] border-[var(--line)]' : 'bg-[var(--surface)] text-[var(--text)] border-[var(--line)] hover:bg-[var(--raised)]' }}">Neutral</a>
            <a href="{{ route('news.index', ['impact' => 'high']) }}" class="px-3 py-1.5 rounded-full text-[var(--warn)] border-[var(--line)] text-[11px] font-medium border no-underline transition {{ request('impact') === 'high' ? 'bg-[var(--warn)] text-white border-[var(--warn)]' : 'bg-[var(--surface)] hover:bg-[var(--raised)]' }}">High impact</a>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('news.refresh') }}" class="m-0 js-loading-form"
                data-loading-title="Waiting..."
                data-loading-subtitle="Fetching today's XAUUSD & global financial news and translating to Khmer...">
                @csrf
                <button type="submit" data-loading-text="Waiting..." class="flex items-center gap-2 px-4 py-2 rounded-lg bg-[var(--brand)] text-white text-[12px] font-semibold hover:opacity-90 transition border-none cursor-pointer shadow-sm disabled:opacity-70 disabled:cursor-wait">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 11-3-6.7"/><path d="M21 3v6h-6"/></svg>
                    Refresh News
                </button>
            </form>
            <button onclick="toggleTranslation()" id="translateBtn" class="flex items-center gap-2 px-4 py-2 rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[12px] font-semibold text-[var(--text)] hover:bg-[var(--raised)] transition cursor-pointer shadow-sm">
                <svg class="w-4 h-4 text-[var(--muted)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 8 6 6"></path><path d="m4 14 6-6 2-3"></path><path d="M2 5h12"></path><path d="M7 2h1"></path><path d="m22 22-5-10-5 10"></path><path d="M14 18h6"></path></svg>
                <span id="translateText">View in English</span>
            </button>
        </div>
    </div>

    <!-- News List -->
    <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] min-w-0">
        <div class="divide-y divide-[var(--line)]">
            @forelse ($news as $item)
            @php
                $biasClass = $item->sentiment === 'bullish' ? 'text-[var(--up)] bg-[var(--up)]/12 border-[var(--up)]/20'
                           : ($item->sentiment === 'bearish' ? 'text-[var(--down)] bg-[var(--down)]/12 border-[var(--down)]/20'
                           : 'text-[var(--muted)] bg-[var(--raised)] border-[var(--line)]');
            @endphp
            <article class="px-5 py-5 hover:bg-[var(--raised)]/40 transition-colors news-article">
                <h3 class="text-[14px] font-semibold leading-snug mb-1 m-0">
                    @if ($item->url)
                        <a href="{{ $item->url }}" target="_blank" rel="noopener" class="text-inherit hover:text-[var(--brand)] transition-colors no-underline">
                            <span class="text-km">{{ $item->title_km ?: $item->title }}</span>
                            <span class="text-en hidden">{{ $item->title }}</span>
                        </a>
                    @else
                        <span class="text-km">{{ $item->title_km ?: $item->title }}</span>
                        <span class="text-en hidden">{{ $item->title }}</span>
                    @endif
                </h3>
                @if ($item->summary || $item->summary_km)
                    <p class="text-[13px] leading-relaxed text-[var(--text)]/80 mt-1.5 mb-3">
                        <span class="text-km">{{ $item->summary_km ?: $item->summary }}</span>
                        <span class="text-en hidden">{{ $item->summary }}</span>
                    </p>
                @else
                    <div class="mb-3"></div>
                @endif
                <div class="flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]">
                    <span class="px-2 py-0.5 rounded border capitalize {{ $biasClass }}">{{ $item->sentiment }}</span>
                    @if ($item->impact === 'high')<span class="px-2 py-0.5 rounded border border-[var(--warn)]/25 bg-[var(--warn)]/10 text-[var(--warn)]">High impact</span>@endif
                    
                    @foreach ($item->symbols ?? [] as $symbol)
                        <span class="px-1.5 py-0.5 rounded border border-[var(--line)] bg-[var(--base)] font-medium">{{ $symbol }}</span>
                    @endforeach

                    <span class="text-[var(--text)]/70 ml-1">{{ $item->source }}</span>
                    <span>· {{ optional($item->published_at)?->diffForHumans() }}</span>
                </div>
            </article>
            @empty
            <p class="px-5 py-6 text-center text-[var(--muted)] m-0">No news found.</p>
            @endforelse
        </div>
    </div>

    <!-- Pagination -->
    <div class="flex items-center justify-between gap-4 px-4 py-3 rounded-xl border border-[var(--line)] bg-[var(--surface)] text-[12px]">
        @if ($news->onFirstPage())
            <span class="text-[var(--muted)] px-3 py-1.5 rounded-lg bg-[var(--base)] cursor-not-allowed">← Previous</span>
        @else
            <a href="{{ $news->previousPageUrl() }}" class="text-[var(--text)] px-3 py-1.5 rounded-lg bg-[var(--raised)] hover:bg-[var(--line)] transition no-underline">← Previous</a>
        @endif
        <span class="font-medium text-[var(--muted)]">Page {{ $news->currentPage() }} of {{ $news->lastPage() }}</span>
        @if ($news->hasMorePages())
            <a href="{{ $news->nextPageUrl() }}" class="text-[var(--text)] px-3 py-1.5 rounded-lg bg-[var(--raised)] hover:bg-[var(--line)] transition no-underline">Next →</a>
        @else
            <span class="text-[var(--muted)] px-3 py-1.5 rounded-lg bg-[var(--base)] cursor-not-allowed">Next →</span>
        @endif
    </div>

</div>

<script>
    let isKhmer = true;
    function toggleTranslation() {
        isKhmer = !isKhmer;
        document.getElementById('translateText').innerText = isKhmer ? 'View in English' : 'មើលជាភាសាខ្មែរ';
        
        document.querySelectorAll('.news-article').forEach(article => {
            const kmElems = article.querySelectorAll('.text-km');
            const enElems = article.querySelectorAll('.text-en');
            
            if (isKhmer) {
                kmElems.forEach(el => el.classList.remove('hidden'));
                enElems.forEach(el => el.classList.add('hidden'));
            } else {
                kmElems.forEach(el => el.classList.add('hidden'));
                enElems.forEach(el => el.classList.remove('hidden'));
            }
        });
    }
</script>
@endsection
