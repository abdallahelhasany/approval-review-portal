<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDelegationRequest;
use App\Models\Delegation;
use App\Models\User;
use App\Services\DelegationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DelegationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return view('delegations.index', [
            'given' => Delegation::query()->with('delegate')->where('delegator_id', $user->id)->latest('starts_on')->get(),
            'received' => Delegation::query()->with('delegator')->where('delegate_id', $user->id)->latest('starts_on')->get(),
            'people' => User::query()->where('id', '!=', $user->id)->orderBy('name')->get(),
        ]);
    }

    public function store(StoreDelegationRequest $request, DelegationService $service): RedirectResponse
    {
        $service->create(
            $request->user(),
            User::findOrFail($request->validated('delegate_id')),
            Carbon::parse($request->validated('starts_on')),
            Carbon::parse($request->validated('ends_on')),
            $request->validated('reason'),
        );

        return redirect()->route('delegations.index')->with('status', 'Delegation saved.');
    }

    public function destroy(Request $request, Delegation $delegation, DelegationService $service): RedirectResponse
    {
        Gate::authorize('revoke', $delegation);
        $service->revoke($delegation, $request->user());

        return redirect()->route('delegations.index')->with('status', 'Delegation revoked. Approvals are back with you.');
    }
}
