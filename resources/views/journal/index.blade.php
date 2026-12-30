@extends('layouts.app')

@section('title', 'Trading Journal')
@section('subtitle', 'Measure performance and trading discipline')

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-1.5">
            @php $curStatus = request('status'); @endphp
            <a href="{{ route('journal.index') }}" class="px-3 py-1.5 rounded-full text-[11px] font-medium border no-underline transition {{ !$curStatus ? 'bg-[var(--text)] text-[var(--base)] border-[var(--text)]' : 'bg-[var(--surface)] text-[var(--muted)] border-[var(--line)] hover:text-[var(--text)]' }}">All</a>
            @foreach(['planned', 'open', 'won', 'lost', 'breakeven', 'cancelled'] as $st)
                <a href="{{ route('journal.index', ['status' => $st]) }}" class="px-3 py-1.5 rounded-full text-[11px] font-medium border capitalize no-underline transition {{ $curStatus === $st ? 'bg-[var(--brand)] text-white border-[var(--brand)]' : 'bg-[var(--surface)] text-[var(--muted)] border-[var(--line)] hover:text-[var(--text)]' }}">{{ $st }}</a>
            @endforeach
        </div>
        <a href="{{ route('journal.create') }}" class="h-9 inline-flex items-center justify-center gap-2 px-4 rounded-lg bg-[var(--brand)] text-white text-[12px] font-semibold hover:opacity-90 transition border-none cursor-pointer no-underline shrink-0">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
            Plan a trade
        </a>
    </div>

    @if(session('success'))
        <div class="flex items-start gap-3 rounded-xl border border-[var(--up)]/25 bg-[var(--up)]/8 px-4 py-3.5">
            <svg class="w-4 h-4 text-[var(--up)] mt-0.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            <p class="text-[13px] leading-relaxed text-[var(--up)] m-0">{{ session('success') }}</p>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-[var(--down)]/25 bg-[var(--down)]/8 px-4 py-3.5 text-[13px] text-[var(--down)]">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 md:gap-5">
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2">Closed trades</div>
            <div class="text-2xl font-bold num">{{ $stats['total'] }}</div>
        </div>
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2">Win rate</div>
            <div class="text-2xl font-bold num">{{ $stats['win_rate'] }}%</div>
        </div>
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2">Net P/L</div>
            <div class="text-2xl font-bold num {{ $stats['net_pnl'] >= 0 ? 'text-[var(--up)]' : 'text-[var(--down)]' }}">${{ number_format($stats['net_pnl'], 2) }}</div>
        </div>
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2">Average R</div>
            <div class="text-2xl font-bold num">{{ number_format($stats['avg_r'], 2) }}R</div>
        </div>
    </div>

    <section>
        <div class="flex items-center justify-between gap-2.5 mb-4 mt-4">
            <h2 class="text-[13px] font-semibold uppercase tracking-[0.14em] m-0">Trade history</h2>
            <span class="num text-[11px] text-[var(--muted)]">{{ $trades->total() }} total</span>
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden min-w-0">
            <div class="overflow-x-auto thin-scroll">
                <table class="w-full text-[13px] min-w-[920px] m-0 border-collapse">
                    <thead>
                        <tr class="text-[10px] uppercase tracking-[0.12em] text-[var(--muted)] border-b border-[var(--line)] bg-[var(--base)]/40">
                            <th class="text-left font-medium px-5 py-3 border-none">Market</th>
                            <th class="text-left font-medium px-3 py-3 border-none">Side</th>
                            <th class="text-left font-medium px-3 py-3 border-none">Strategy</th>
                            <th class="text-right font-medium px-3 py-3 border-none">Entry / SL / TP</th>
                            <th class="text-right font-medium px-3 py-3 border-none">Risk / Lot</th>
                            <th class="text-left font-medium px-3 py-3 border-none">Status</th>
                            <th class="text-right font-medium px-3 py-3 border-none">P/L &amp; R</th>
                            <th class="text-right font-medium px-3 py-3 border-none">Date</th>
                            <th class="text-right font-medium px-5 py-3 border-none">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--line)]">
                        @forelse($trades as $trade)
                        @php
                            $stClass = match($trade->status) {
                                'won' => 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10',
                                'lost' => 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10',
                                'open' => 'text-[var(--brand)] border-[var(--brand)]/25 bg-[var(--brand)]/10',
                                'breakeven' => 'text-[var(--warn)] border-[var(--warn)]/25 bg-[var(--warn)]/10',
                                default => 'text-[var(--muted)] border-[var(--line)] bg-[var(--raised)]',
                            };
                        @endphp
                        <tr class="hover:bg-[var(--raised)]/50 transition-colors">
                            <td class="px-5 py-3.5 font-semibold border-none">
                                <span class="block">{{ $trade->market->symbol }}</span>
                                <span class="num text-[10px] text-[var(--muted)] font-normal">{{ $trade->timeframe }}</span>
                            </td>
                            <td class="px-3 py-3.5 border-none">
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded border {{ $trade->direction === 'buy' ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10' }}">{{ strtoupper($trade->direction) }}</span>
                            </td>
                            <td class="px-3 py-3.5 text-[var(--muted)] border-none">{{ $trade->strategy ?: '—' }}</td>
                            <td class="num px-3 py-3.5 text-right border-none text-[12px]">
                                <span class="block font-semibold">{{ number_format($trade->entry, $trade->market->precision()) }}</span>
                                <span class="block text-[10px] text-[var(--muted)]">
                                    SL <span class="text-[var(--down)]">{{ number_format($trade->stop_loss, $trade->market->precision()) }}</span>
                                    @if($trade->take_profit)
                                        · TP <span class="text-[var(--up)]">{{ number_format($trade->take_profit, $trade->market->precision()) }}</span>
                                    @endif
                                </span>
                            </td>
                            <td class="num px-3 py-3.5 text-right border-none text-[12px]">
                                <span class="block">${{ number_format($trade->risk_amount, 2) }}</span>
                                <span class="block text-[10px] text-[var(--muted)]">{{ $trade->lot_size }} lot</span>
                            </td>
                            <td class="px-3 py-3.5 border-none">
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded border uppercase tracking-wider {{ $stClass }}">{{ $trade->status }}</span>
                            </td>
                            <td class="num px-3 py-3.5 text-right font-semibold border-none {{ ($trade->profit_loss ?? 0) >= 0 ? 'text-[var(--up)]' : 'text-[var(--down)]' }}">
                                <span class="block">{{ $trade->profit_loss === null ? '—' : (($trade->profit_loss >= 0 ? '+$' : '-$').number_format(abs($trade->profit_loss), 2)) }}</span>
                                @if($trade->r_multiple !== null)
                                    <span class="block text-[10px] text-[var(--muted)] font-normal">{{ number_format($trade->r_multiple, 2) }}R</span>
                                @endif
                            </td>
                            <td class="num px-3 py-3.5 text-right text-[12px] text-[var(--muted)] border-none">{{ $trade->created_at->format('d M Y') }}</td>
                            <td class="px-5 py-3.5 text-right border-none">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                        onclick="openJournalModal(this)"
                                        data-action="{{ route('journal.update', $trade) }}"
                                        data-symbol="{{ $trade->market->symbol }}"
                                        data-direction="{{ strtoupper($trade->direction) }}"
                                        data-status="{{ $trade->status }}"
                                        data-exit="{{ $trade->exit_price }}"
                                        data-pnl="{{ $trade->profit_loss }}"
                                        data-r="{{ $trade->r_multiple }}"
                                        data-score="{{ $trade->execution_score }}"
                                        data-notes="{{ $trade->review_notes }}"
                                        class="px-2.5 py-1.5 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11px] font-semibold text-[var(--text)] hover:border-[var(--brand)] transition cursor-pointer">
                                        Update
                                    </button>
                                    <form method="POST" action="{{ route('journal.destroy', $trade) }}" class="m-0" onsubmit="return confirm('Delete this trade from your journal?');">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="Delete" class="w-7 h-7 grid place-items-center rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--down)] hover:border-[var(--down)]/30 hover:bg-[var(--down)]/10 transition cursor-pointer">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="9" class="px-5 py-8 text-center text-[var(--muted)] border-none">No trades found. Start by planning your first trade.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Mobile Cards -->
        <div class="md:hidden space-y-3">
            @forelse($trades as $trade)
            <article class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-[14px]">{{ $trade->market->symbol }}</span>
                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded border {{ $trade->direction === 'buy' ? 'text-[var(--up)] border-[var(--up)]/25 bg-[var(--up)]/10' : 'text-[var(--down)] border-[var(--down)]/25 bg-[var(--down)]/10' }}">{{ strtoupper($trade->direction) }}</span>
                        <span class="text-[10px] text-[var(--muted)]">{{ $trade->timeframe }}</span>
                    </div>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded border uppercase bg-[var(--raised)] border-[var(--line)] text-[var(--muted)]">{{ $trade->status }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2 text-[12px] num">
                    <div><span class="block text-[10px] text-[var(--muted)]">Entry</span>{{ number_format($trade->entry, $trade->market->precision()) }}</div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Risk</span>${{ number_format($trade->risk_amount, 2) }}</div>
                    <div><span class="block text-[10px] text-[var(--muted)]">P/L</span><span class="{{ ($trade->profit_loss ?? 0) >= 0 ? 'text-[var(--up)]' : 'text-[var(--down)]' }}">{{ $trade->profit_loss === null ? '—' : '$'.number_format($trade->profit_loss, 2) }}</span></div>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-[var(--line)]">
                    <span class="num text-[11px] text-[var(--muted)]">{{ $trade->created_at->format('d M Y') }}</span>
                    <div class="flex items-center gap-2">
                        <button type="button"
                            onclick="openJournalModal(this)"
                            data-action="{{ route('journal.update', $trade) }}"
                            data-symbol="{{ $trade->market->symbol }}"
                            data-direction="{{ strtoupper($trade->direction) }}"
                            data-status="{{ $trade->status }}"
                            data-exit="{{ $trade->exit_price }}"
                            data-pnl="{{ $trade->profit_loss }}"
                            data-r="{{ $trade->r_multiple }}"
                            data-score="{{ $trade->execution_score }}"
                            data-notes="{{ $trade->review_notes }}"
                            class="px-3 py-1.5 rounded-lg border border-[var(--line)] bg-[var(--raised)] text-[11px] font-semibold text-[var(--text)] cursor-pointer">
                            Update
                        </button>
                        <form method="POST" action="{{ route('journal.destroy', $trade) }}" class="m-0" onsubmit="return confirm('Delete this trade?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[11px] font-semibold text-[var(--down)] cursor-pointer">Delete</button>
                        </form>
                    </div>
                </div>
            </article>
            @empty
            <p class="text-center text-[var(--muted)] py-6">No trades found.</p>
            @endforelse
        </div>

        @if($trades->hasPages())
            <div class="mt-4 flex items-center justify-between gap-4 px-4 py-3 rounded-xl border border-[var(--line)] bg-[var(--surface)] text-[12px]">
                @if ($trades->onFirstPage())
                    <span class="text-[var(--muted)] px-3 py-1.5 rounded-lg bg-[var(--base)] cursor-not-allowed">← Previous</span>
                @else
                    <a href="{{ $trades->previousPageUrl() }}" class="text-[var(--text)] px-3 py-1.5 rounded-lg bg-[var(--raised)] hover:bg-[var(--line)] transition no-underline">← Previous</a>
                @endif
                <span class="text-[var(--muted)]">Page <span class="num font-semibold text-[var(--text)]">{{ $trades->currentPage() }}</span> of <span class="num">{{ $trades->lastPage() }}</span></span>
                @if ($trades->hasMorePages())
                    <a href="{{ $trades->nextPageUrl() }}" class="text-[var(--text)] px-3 py-1.5 rounded-lg bg-[var(--raised)] hover:bg-[var(--line)] transition no-underline">Next →</a>
                @else
                    <span class="text-[var(--muted)] px-3 py-1.5 rounded-lg bg-[var(--base)] cursor-not-allowed">Next →</span>
                @endif
            </div>
        @endif
    </section>
</div>

<!-- Update Trade Modal -->
<div id="journalModal" class="hidden fixed inset-0 z-[80] bg-black/70 backdrop-blur-sm items-center justify-center p-4">
    <div class="w-full max-w-lg rounded-2xl border border-[var(--line)] bg-[var(--surface)] shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-[var(--line)] bg-[var(--base)]/40 flex items-center justify-between">
            <div>
                <h3 id="jmTitle" class="text-[14px] font-semibold m-0">Update trade</h3>
                <p class="text-[11px] text-[var(--muted)] m-0 mt-0.5">Record outcome, P/L and execution review</p>
            </div>
            <button type="button" onclick="closeJournalModal()" class="w-8 h-8 grid place-items-center rounded-lg text-[var(--muted)] hover:text-[var(--text)] hover:bg-[var(--raised)] border-none bg-transparent cursor-pointer text-lg">&times;</button>
        </div>
        <form id="jmForm" method="POST" action="" class="p-6 space-y-4">
            @csrf @method('PATCH')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1.5">
                    <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Status</label>
                    <select id="jmStatus" name="status" class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] font-medium px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)]">
                        <option value="planned">Planned</option>
                        <option value="open">Open</option>
                        <option value="won">Won</option>
                        <option value="lost">Lost</option>
                        <option value="breakeven">Breakeven</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Exit Price</label>
                    <input id="jmExit" type="number" step="any" name="exit_price" class="num bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)]">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Profit / Loss ($)</label>
                    <input id="jmPnl" type="number" step="0.01" name="profit_loss" placeholder="e.g. 200 or -100" class="num bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)]">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">R-Multiple (auto if blank)</label>
                    <input id="jmR" type="number" step="0.01" name="r_multiple" placeholder="e.g. 2.0" class="num bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)]">
                </div>
                <div class="sm:col-span-2 flex flex-col gap-1.5">
                    <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Execution Score (1–10)</label>
                    <input id="jmScore" type="number" min="1" max="10" name="execution_score" placeholder="8" class="num bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)]">
                </div>
                <div class="sm:col-span-2 flex flex-col gap-1.5">
                    <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Review Notes</label>
                    <textarea id="jmNotes" name="review_notes" rows="3" placeholder="Did you follow your trading plan?" class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] resize-y"></textarea>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 pt-3 border-t border-[var(--line)]">
                <button type="button" onclick="closeJournalModal()" class="px-4 py-2 rounded-lg border border-[var(--line)] bg-[var(--surface)] text-[12px] font-semibold text-[var(--text)] hover:bg-[var(--raised)] cursor-pointer">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-[var(--brand)] text-white text-[12px] font-semibold hover:opacity-90 border-none cursor-pointer">Save update</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openJournalModal(btn) {
    const modal = document.getElementById('journalModal');
    document.getElementById('jmForm').action = btn.dataset.action;
    document.getElementById('jmTitle').textContent = 'Update ' + btn.dataset.direction + ' ' + btn.dataset.symbol;
    document.getElementById('jmStatus').value = btn.dataset.status || 'planned';
    document.getElementById('jmExit').value = btn.dataset.exit || '';
    document.getElementById('jmPnl').value = btn.dataset.pnl || '';
    document.getElementById('jmR').value = btn.dataset.r || '';
    document.getElementById('jmScore').value = btn.dataset.score || '';
    document.getElementById('jmNotes').value = btn.dataset.notes || '';
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}
function closeJournalModal() {
    const modal = document.getElementById('journalModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}
document.getElementById('journalModal')?.addEventListener('click', function (e) {
    if (e.target === this) closeJournalModal();
});
</script>
@endpush
@endsection
