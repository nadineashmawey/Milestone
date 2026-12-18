<?php

namespace App\Http\Controllers;

use App\Support\CurrentUser;
use App\Support\DashboardRoute;
use Illuminate\Http\RedirectResponse;

class TourController extends Controller
{
    /** The person finished or skipped the first-visit tour, so it doesn't open by itself again. */
    public function __invoke(): RedirectResponse
    {
        $person = CurrentUser::get();
        abort_if($person === null, 403);
        $person->forceFill(['preferences' => [...($person->preferences ?? []), 'tour_seen' => true]])->save();

        return redirect()->to(DashboardRoute::url($person));
    }
}
