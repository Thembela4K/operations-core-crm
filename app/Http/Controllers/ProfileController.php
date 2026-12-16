<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function password(Request $request): View
    {
        abort_unless($request->user()->canChangeOwnPassword(), 403);

        return view('profile.password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canChangeOwnPassword(), 403);

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        $request->user()->forceFill([
            'password' => $data['password'],
        ])->save();

        return back()->with('success', 'Password changed.');
    }
}
