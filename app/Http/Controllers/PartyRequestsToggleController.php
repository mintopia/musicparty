<?php

namespace App\Http\Controllers;

use App\Models\Party;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PartyRequestsToggleController extends Controller
{
    public function __invoke(Request $request, Party $party): RedirectResponse
    {
        $validated = $request->validate(['allow_requests' => ['required', 'boolean']]);

        $party->allow_requests = (bool) $validated['allow_requests'];
        $party->save();

        return back();
    }
}
