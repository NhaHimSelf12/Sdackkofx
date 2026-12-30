<?php

namespace App\Http\Controllers;

use App\Models\EaBot;
use App\Models\Market;
use App\Models\NewsItem;
use App\Models\Signal;
use App\Models\TradeJournal;
use App\Models\User;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(Request $request)
    {
        $this->guard($request);
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            }))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.index', [
            'stats' => [
                'users' => User::count(),
                'markets' => Market::count(),
                'signals' => Signal::where('strategy', '!=', 'TECH')->count(),
                'trades' => TradeJournal::count(),
                'news' => NewsItem::count(),
                'running_bots' => EaBot::where('status', 'running')->count(),
            ],
            'system' => [
                'queue' => strtoupper((string) config('queue.default', 'sync')),
                'cache' => strtoupper((string) config('cache.default', 'file')),
                'last_scan' => Market::max('analyzed_at'),
            ],
            'users' => $users,
            'search' => $q,
        ]);
    }

    public function userRole(Request $request, User $user)
    {
        $this->guard($request);
        $data = $request->validate(['role' => ['required', 'in:trader,admin']]);

        if ($user->id === $request->user()->id && $data['role'] !== 'admin') {
            return back()->with('warning', 'You cannot demote your own admin account.');
        }

        $user->update($data);

        return back()->with('success', "Updated {$user->name}'s role to {$data['role']}.");
    }
}
