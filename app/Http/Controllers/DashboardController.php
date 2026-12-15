<?php

namespace App\Http\Controllers;

use App\Models\TruckCheck;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The first screen after signing in. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('dashboard', [
            'user' => $user,
            'units' => Unit::with(['station', 'latestTruckCheck', 'latestMileageEntry'])->orderBy('name')->get(),
            // Only supervisors and administrators review deficiencies (A6).
            'openDeficiencies' => $user->can('viewAny', TruckCheck::class)
                ? TruckCheck::needingReview()->count()
                : null,
        ]);
    }
}
