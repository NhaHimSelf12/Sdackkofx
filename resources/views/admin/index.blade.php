@extends('layouts.app')
@section('title','Admin Control Center')
@section('subtitle','System health, users and content')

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

    <!-- Stats Grid -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 md:gap-5">
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2 font-semibold">Users</div>
            <div class="text-2xl font-bold num">{{ $stats['users'] }}</div>
        </div>
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2 font-semibold">Markets</div>
            <div class="text-2xl font-bold num">{{ $stats['markets'] }}</div>
        </div>
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2 font-semibold">Signals</div>
            <div class="text-2xl font-bold num">{{ $stats['signals'] }}</div>
        </div>
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
            <div class="text-[11px] uppercase tracking-[0.12em] text-[var(--muted)] mb-2 font-semibold">Journal trades</div>
            <div class="text-2xl font-bold num">{{ $stats['trades'] }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Users Table with Search & Pagination -->
        <div class="lg:col-span-2 rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-[var(--line)] bg-[var(--base)]/40 flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-[13px] font-semibold uppercase tracking-[0.14em] m-0">Users ({{ $users->total() }})</h3>
                <form method="GET" action="{{ route('admin.index') }}" class="flex items-center gap-2 m-0">
                    <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Search name or email..."
                        class="h-8 px-3 rounded-lg border border-[var(--line)] bg-[var(--base)] text-[var(--text)] text-[12px] outline-none focus:border-[var(--brand)] w-48 sm:w-56">
                    <button type="submit" class="h-8 px-3 rounded-lg bg-[var(--raised)] border border-[var(--line)] text-[11px] font-semibold text-[var(--text)] hover:border-[var(--brand)] cursor-pointer transition">Search</button>
                    @if(!empty($search))
                        <a href="{{ route('admin.index') }}" class="text-[11px] text-[var(--muted)] hover:text-[var(--down)] no-underline">Clear</a>
                    @endif
                </form>
            </div>

            <div class="overflow-x-auto thin-scroll flex-1">
                <table class="w-full text-[13px] min-w-[520px] m-0 border-collapse">
                    <thead>
                        <tr class="text-[10px] uppercase tracking-[0.12em] text-[var(--muted)] border-b border-[var(--line)]">
                            <th class="text-left font-medium px-5 py-3 border-none">Name</th>
                            <th class="text-left font-medium px-3 py-3 border-none">Email</th>
                            <th class="text-left font-medium px-3 py-3 border-none">Role</th>
                            <th class="text-left font-medium px-5 py-3 border-none">Joined</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--line)]">
                        @forelse($users as $user)
                        @php $isSelf = $user->id === auth()->id(); @endphp
                        <tr class="hover:bg-[var(--raised)]/50 transition-colors">
                            <td class="px-5 py-3.5 font-semibold border-none">
                                {{ $user->name }}
                                @if($isSelf)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-[var(--brand)]/15 text-[var(--brand)]">You</span>@endif
                            </td>
                            <td class="px-3 py-3.5 text-[var(--muted)] border-none">{{ $user->email }}</td>
                            <td class="px-3 py-3.5 border-none">
                                <form method="POST" action="{{ route('admin.users.role', $user) }}" class="m-0">
                                    @csrf @method('PATCH')
                                    <select name="role" onchange="this.form.submit()" @disabled($isSelf)
                                        title="{{ $isSelf ? 'Cannot change your own admin role' : 'Change user role' }}"
                                        class="bg-[var(--raised)] border border-[var(--line)] text-[var(--text)] text-[11px] font-semibold px-2 py-1 rounded outline-none cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed hover:border-[var(--brand)]/50 transition-colors focus:border-[var(--brand)]">
                                        <option value="trader" @selected($user->role !== 'admin')>Trader</option>
                                        <option value="admin" @selected($user->role === 'admin')>Admin</option>
                                    </select>
                                </form>
                            </td>
                            <td class="num px-5 py-3.5 text-[11px] text-[var(--muted)] border-none">{{ $user->created_at->diffForHumans() }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="px-5 py-6 text-center text-[var(--muted)] border-none">No users match your search.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($users->hasPages())
                <div class="flex items-center justify-between gap-4 px-5 py-3 border-t border-[var(--line)] bg-[var(--base)]/30 text-[12px]">
                    @if ($users->onFirstPage())
                        <span class="text-[var(--muted)] px-3 py-1 rounded-lg bg-[var(--base)] cursor-not-allowed">← Previous</span>
                    @else
                        <a href="{{ $users->previousPageUrl() }}" class="text-[var(--text)] px-3 py-1 rounded-lg bg-[var(--raised)] hover:bg-[var(--line)] transition no-underline">← Previous</a>
                    @endif
                    <span class="text-[var(--muted)]">Page <span class="num font-semibold text-[var(--text)]">{{ $users->currentPage() }}</span> of <span class="num">{{ $users->lastPage() }}</span></span>
                    @if ($users->hasMorePages())
                        <a href="{{ $users->nextPageUrl() }}" class="text-[var(--text)] px-3 py-1 rounded-lg bg-[var(--raised)] hover:bg-[var(--line)] transition no-underline">Next →</a>
                    @else
                        <span class="text-[var(--muted)] px-3 py-1 rounded-lg bg-[var(--base)] cursor-not-allowed">Next →</span>
                    @endif
                </div>
            @endif
        </div>

        <!-- System Status -->
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden flex flex-col self-start">
            <div class="px-5 py-4 border-b border-[var(--line)] bg-[var(--base)]/40">
                <h3 class="text-[13px] font-semibold uppercase tracking-[0.14em] m-0">System status</h3>
            </div>
            <div class="p-5 flex flex-col gap-4">
                <div class="flex items-center justify-between text-[13px]">
                    <span class="flex items-center gap-2.5 text-[var(--muted)]">
                        <span class="relative w-1.5 h-1.5 rounded-full bg-[var(--up)] text-[var(--up)] pulse"></span>
                        Market engine
                    </span>
                    <strong class="text-[var(--up)] font-semibold">Online</strong>
                </div>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[var(--muted)]">Last market scan</span>
                    <strong class="num text-[12px] font-semibold">{{ $system['last_scan'] ? \Carbon\Carbon::parse($system['last_scan'])->diffForHumans() : 'Never' }}</strong>
                </div>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[var(--muted)]">Running EA bots</span>
                    <strong class="num font-semibold">{{ $stats['running_bots'] }}</strong>
                </div>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[var(--muted)]">News records</span>
                    <strong class="num font-semibold">{{ $stats['news'] }}</strong>
                </div>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[var(--muted)]">Scheduler</span>
                    <strong class="text-[11px] font-bold px-2 py-0.5 rounded border border-[var(--brand)]/25 bg-[var(--brand)]/10 text-[var(--brand)] tracking-wide">EVERY 5 MIN</strong>
                </div>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[var(--muted)]">Cache / Queue</span>
                    <strong class="text-[11px] font-bold px-2 py-0.5 rounded border border-[var(--muted)]/25 bg-[var(--muted)]/10 text-[var(--muted)] tracking-wide">{{ $system['cache'] }} · {{ $system['queue'] }}</strong>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection
