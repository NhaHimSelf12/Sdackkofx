@extends('layouts.app')

@section('title', 'Profile & Settings')
@section('subtitle', 'Manage your account, trading capital, risk defaults and security')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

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

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf

        <!-- Profile Identity Card -->
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden">
            <div class="px-6 py-4 border-b border-[var(--line)] bg-[var(--base)]/40 flex items-center justify-between">
                <h2 class="text-[14px] font-semibold m-0">Account identity</h2>
                <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded border border-[var(--brand)]/25 bg-[var(--brand)]/10 text-[var(--brand)]">{{ ucfirst($user->role) }}</span>
            </div>

            <div class="p-6 space-y-6">
                <div class="flex flex-col sm:flex-row items-center gap-5">
                    <div class="relative shrink-0">
                        @if($user->avatar)
                            <img id="avatarPreview"
                                src="{{ str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/' . $user->avatar) }}"
                                alt="Avatar"
                                class="w-24 h-24 rounded-full object-cover border-2 border-[var(--brand)] bg-[var(--base)]">
                        @else
                            <div id="avatarFallback"
                                class="w-24 h-24 rounded-full bg-[var(--brand)]/15 text-[var(--brand)] grid place-items-center text-3xl font-bold border-2 border-[var(--brand)]">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </div>
                        @endif
                        <label for="avatar" title="Upload photo"
                            class="absolute bottom-0 right-0 w-8 h-8 rounded-full bg-[var(--brand)] text-white grid place-items-center cursor-pointer border-2 border-[var(--surface)] shadow-md hover:opacity-90 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                        </label>
                        <input type="file" id="avatar" name="avatar" class="hidden" accept="image/*">
                    </div>
                    <div class="text-center sm:text-left">
                        <p class="text-[14px] font-semibold m-0">{{ $user->name }}</p>
                        <p class="text-[12px] text-[var(--muted)] m-0 mt-1">{{ $user->email }}</p>
                        <p class="text-[11px] text-[var(--muted)] m-0 mt-2">Click the + icon to upload a new avatar (max 2 MB).</p>
                        @error('avatar')<p class="text-[11px] text-[var(--down)] m-0 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 pt-4 border-t border-[var(--line)]">
                    <div class="flex flex-col gap-2">
                        <label for="name" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Display Name</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required
                            class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-4 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] focus:ring-1 focus:ring-[var(--brand)] transition">
                        @error('name')<span class="text-[11px] text-[var(--down)]">{{ $message }}</span>@enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Email Address</label>
                        <input type="email" value="{{ $user->email }}" disabled
                            class="bg-[var(--raised)] border border-[var(--line)] text-[var(--muted)] text-[13px] px-4 py-2.5 rounded-lg cursor-not-allowed">
                    </div>
                </div>
            </div>
        </div>

        <!-- Trading Defaults Card -->
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden">
            <div class="px-6 py-4 border-b border-[var(--line)] bg-[var(--base)]/40">
                <h2 class="text-[14px] font-semibold m-0">Trading &amp; risk defaults</h2>
                <p class="text-[11px] text-[var(--muted)] m-0 mt-0.5">Used automatically by Risk Calculator and Trading Journal position sizing</p>
            </div>

            <div class="p-6 grid grid-cols-1 sm:grid-cols-3 gap-5">
                <div class="flex flex-col gap-2">
                    <label for="account_balance" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Account Balance ($)</label>
                    <input type="number" step="0.01" min="0" id="account_balance" name="account_balance" value="{{ old('account_balance', $user->account_balance) }}" required
                        class="num bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-4 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] focus:ring-1 focus:ring-[var(--brand)] transition">
                    @error('account_balance')<span class="text-[11px] text-[var(--down)]">{{ $message }}</span>@enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="default_risk_pct" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Default Risk (%)</label>
                    <input type="number" step="0.1" min="0.1" max="10" id="default_risk_pct" name="default_risk_pct" value="{{ old('default_risk_pct', $user->default_risk_pct) }}" required
                        class="num bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-4 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] focus:ring-1 focus:ring-[var(--brand)] transition">
                    @error('default_risk_pct')<span class="text-[11px] text-[var(--down)]">{{ $message }}</span>@enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="timezone" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Timezone</label>
                    <select id="timezone" name="timezone" class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-3 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] cursor-pointer">
                        @foreach(['Asia/Phnom_Penh', 'Asia/Bangkok', 'Asia/Singapore', 'Asia/Tokyo', 'Europe/London', 'America/New_York', 'UTC'] as $tz)
                            <option value="{{ $tz }}" @selected(old('timezone', $user->timezone ?: 'Asia/Phnom_Penh') === $tz)>{{ $tz }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Password Update Card -->
        <div class="rounded-xl border border-[var(--line)] bg-[var(--surface)] overflow-hidden">
            <div class="px-6 py-4 border-b border-[var(--line)] bg-[var(--base)]/40">
                <h2 class="text-[14px] font-semibold m-0">Security &amp; password</h2>
                <p class="text-[11px] text-[var(--muted)] m-0 mt-0.5">Leave blank if you do not want to change your password</p>
            </div>

            <div class="p-6 grid grid-cols-1 sm:grid-cols-3 gap-5">
                @if(!$user->google_id)
                <div class="flex flex-col gap-2">
                    <label for="current_password" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Current Password</label>
                    <input type="password" id="current_password" name="current_password"
                        class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-4 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] transition">
                    @error('current_password')<span class="text-[11px] text-[var(--down)]">{{ $message }}</span>@enderror
                </div>
                @endif

                <div class="flex flex-col gap-2">
                    <label for="new_password" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">New Password</label>
                    <input type="password" id="new_password" name="new_password" placeholder="Min 8 characters"
                        class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-4 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] transition">
                    @error('new_password')<span class="text-[11px] text-[var(--down)]">{{ $message }}</span>@enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="new_password_confirmation" class="text-[11px] font-semibold uppercase tracking-wider text-[var(--muted)]">Confirm Password</label>
                    <input type="password" id="new_password_confirmation" name="new_password_confirmation"
                        class="bg-[var(--base)] border border-[var(--line)] text-[var(--text)] text-[13px] px-4 py-2.5 rounded-lg outline-none focus:border-[var(--brand)] transition">
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-6 py-3 rounded-lg bg-[var(--brand)] text-white text-[13px] font-semibold hover:opacity-90 transition border-none cursor-pointer shadow-lg shadow-[var(--brand)]/20">
                Save Changes
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
document.getElementById('avatar')?.addEventListener('change', function (e) {
    if (!e.target.files || !e.target.files[0]) return;
    const reader = new FileReader();
    reader.onload = function (event) {
        const preview = document.getElementById('avatarPreview');
        const fallback = document.getElementById('avatarFallback');
        if (preview) {
            preview.src = event.target.result;
        } else if (fallback) {
            const img = document.createElement('img');
            img.id = 'avatarPreview';
            img.src = event.target.result;
            img.alt = 'Avatar';
            img.className = 'w-24 h-24 rounded-full object-cover border-2 border-[var(--brand)] bg-[var(--base)]';
            fallback.parentNode.replaceChild(img, fallback);
        }
    };
    reader.readAsDataURL(e.target.files[0]);
});
</script>
@endpush
@endsection
