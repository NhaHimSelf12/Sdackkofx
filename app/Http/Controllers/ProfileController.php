<?php

namespace App\Http\Controllers;

use App\Services\ImgBBService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function edit()
    {
        return view('profile.edit', [
            'user' => auth()->user(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $rules = [
            'name'             => ['required', 'string', 'max:255'],
            'avatar'           => ['nullable', 'image', 'max:2048'],
            'account_balance'  => ['required', 'numeric', 'min:0', 'max:10000000'],
            'default_risk_pct' => ['required', 'numeric', 'min:0.1', 'max:10'],
            'timezone'         => ['nullable', 'timezone:all'],
        ];

        if ($request->filled('new_password')) {
            if (! $user->google_id) {
                $rules['current_password'] = ['required', 'current_password'];
            }
            $rules['new_password'] = ['required', 'string', 'min:8', 'confirmed'];
        }

        $data = $request->validate($rules);

        $user->name = $data['name'];
        $user->account_balance = $data['account_balance'];
        $user->default_risk_pct = $data['default_risk_pct'];
        if (! empty($data['timezone'])) {
            $user->timezone = $data['timezone'];
        }

        if ($request->filled('new_password')) {
            $user->password = Hash::make($data['new_password']);
        }

        if ($request->hasFile('avatar')) {
            $imgbb = new ImgBBService();
            $url = $imgbb->upload($request->file('avatar'));

            if ($url) {
                $user->avatar = $url;
            } else {
                if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
                    Storage::disk('public')->delete($user->avatar);
                }
                $path = $request->file('avatar')->store('avatars', 'public');
                $user->avatar = $path;
            }
        }

        $user->save();

        return redirect()->back()->with('success', 'Profile & trading settings updated successfully.');
    }
}
