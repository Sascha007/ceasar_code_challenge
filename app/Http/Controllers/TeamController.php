<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    /**
     * Show the team page.
     */
    public function show(Team $team)
    {
        $team->load(['competition', 'puzzle']);

        // Die View serialisiert das Team per @json – Lösung und Verschiebung
        // dürfen nicht im Quelltext der Seite landen.
        $team->puzzle?->makeHidden(['plaintext', 'shift']);

        return view('team.show', compact('team'));
    }

    /**
     * Mark the team as ready.
     */
    public function ready(Team $team)
    {
        $team->load('competition');

        if (! $team->markReady()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Team konnte nicht als bereit markiert werden.',
            ]);
        }

        return response()->json([
            'status' => 'success',
        ]);
    }

    /**
     * Submit a solution.
     */
    public function submit(Request $request, Team $team)
    {
        $request->validate([
            'solution' => 'required|string',
        ]);

        $success = $team->recordAttempt($request->solution);

        if (! $success) {
            return response()->json([
                'status' => 'error',
                'message' => 'Lösung konnte nicht eingereicht werden.',
                'attempts' => $team->attempts,
            ]);
        }

        $team->refresh();

        if ($team->isSolved()) {
            $time = $team->solved_at->diffInSeconds($team->competition->started_at);

            return response()->json([
                'status' => 'success',
                'message' => 'Richtig! Glückwunsch!',
                'attempts' => $team->attempts,
                'time' => $time,
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Leider falsch. Versuche es noch einmal!',
            'attempts' => $team->attempts,
        ]);
    }
}
