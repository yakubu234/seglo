<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Sale\Models\Register;
use Symfony\Component\HttpFoundation\Response;

class EnsureRegisterOpen
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is authenticated
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $userId = Auth::id();
        $outletId = session('outlet.outlet_id');
        $companyId = session('company.company_id');

        // Check if outlet is set
        if (!$outletId) {
            return redirect()->route('outlet.index')->with('error', 'Please select an outlet first.');
        }

        // Skip register check for register routes themselves
        if ($request->is('register/*')) {
            return $next($request);
        }

        // Check if user has an open register
        // Register is open if:
        // 1. A record exists, AND
        // 2. Latest record has register_status = 1 (open)
        // Register is closed if:
        // 1. No record exists, OR
        // 2. Latest record has register_status = 2 (closed)
        // Seglo POS: never send the user to the "Open Register" screen. If no register is open,
        // open one automatically on the outlet's default counter with zero opening balances.
        if (!Register::isUserRegisterOpen($userId, $outletId, $companyId)) {
            Register::openDefault($userId, (int) $outletId, (int) $companyId);
        }

        return $next($request);
    }
}
