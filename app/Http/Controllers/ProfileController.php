<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Services\ProfileService;
use App\Support\CurrentUser;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request, ZinaDemoData $demo, ProfileService $profiles): View|RedirectResponse
    {
        $user = CurrentUser::get();
        if (! $user) {
            return redirect()->guest(route('login'));
        }

        $state = $demo->state($request);

        return view('zina.profile.edit', [
            'state' => $state,
            'profile' => $profiles->build($user, newAccount: $state === 'empty'),
            'categories' => ZinaDemoData::NOTIFICATION_CATEGORIES,
            'channels' => ZinaDemoData::NOTIFICATION_CHANNELS,
            'options' => ZinaDemoData::DISPLAY_OPTIONS,
        ]);
    }

    public function update(UpdateProfileRequest $request, ProfileService $profiles): RedirectResponse
    {
        $user = CurrentUser::get();
        if (! $user) {
            return redirect()->guest(route('login'));
        }

        $profiles->save($user, $request->validated());

        return redirect()->route('profile.edit')->with('profile_saved', true);
    }
}
