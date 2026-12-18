<?php

namespace App\Http\Controllers;

use App\Models\PersonalReminder;
use App\Services\CalendarFeed;
use App\Services\TaskBoard;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** FR-73: one calendar for students, professors and TAs, with personal reminders. */
class CalendarController extends Controller
{
    /** Enough for a term without letting one account fill the table. */
    private const MOST_REMINDERS = 200;

    public function index(Request $request, CalendarFeed $feed, TaskBoard $board): View
    {
        $today = $board->now()->startOfDay();
        $asked = (string) $request->query('month');
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) ? CarbonImmutable::parse($asked.'-01') : $today->startOfMonth();
        $firstDay = ['saturday' => 6, 'sunday' => 0, 'monday' => 1][$request->user()->preferences['week_start'] ?? 'saturday'] ?? 6;
        $from = $month->subDays(($month->dayOfWeek - $firstDay + 7) % 7);
        $to = $month->endOfMonth();
        $to = $to->addDays(6 - ($to->dayOfWeek - $firstDay + 7) % 7);
        $events = $feed->between($request->user(), $from, $to);

        return view('calendar.index', [
            'today' => $today, 'month' => $month, 'route' => $this->route($request),
            'days' => collect(range(0, (int) $from->diffInDays($to->startOfDay())))->map(fn ($day) => $from->addDays($day)),
            'byDay' => $events->groupBy(fn ($event) => $event['at']->format('Y-m-d')),
            'inMonth' => $events->filter(fn ($event) => $event['at']->isSameMonth($month))->groupBy(fn ($event) => $event['at']->format('Y-m-d')),
            'reminders' => PersonalReminder::where('user_id', $request->user()->id)->whereNull('sent_at')->orderBy('remind_at')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'remind_at' => ['required', 'date', 'after:now', 'before:+2 years'],
        ], ['remind_at.after' => 'Choose a time that hasn’t passed yet.', 'remind_at.before' => 'Choose a time within two years.'], ['title' => 'reminder', 'remind_at' => 'time']);
        if (PersonalReminder::where('user_id', $request->user()->id)->whereNull('sent_at')->count() >= self::MOST_REMINDERS) {
            return back()->withInput()->withErrors(['title' => 'You have '.self::MOST_REMINDERS.' reminders waiting. Delete one first.']);
        }
        $reminder = PersonalReminder::create($data + ['user_id' => $request->user()->id]);

        return redirect()->route($this->route($request), ['month' => $reminder->remind_at->format('Y-m')])
            ->with('success', 'We’ll remind you on '.$reminder->remind_at->display('M j').' at '.$reminder->remind_at->display('g:i A').'.');
    }

    public function destroy(Request $request, PersonalReminder $reminder): RedirectResponse
    {
        abort_unless($reminder->user_id === $request->user()->id, 404);
        $reminder->delete();

        return back()->with('success', 'Deleted “'.$reminder->title.'”.');
    }

    private function route(Request $request): string
    {
        return Navigation::normalise((string) $request->user()->role).'.calendar.index';
    }
}
