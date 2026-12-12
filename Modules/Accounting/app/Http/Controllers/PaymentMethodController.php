<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Accounting\Models\PaymentMethod;

class PaymentMethodController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if (request()->ajax()) {
            $length = request()->length ?? 10;
            $start = request()->start ?? 0;
            $search = request()->search['value'] ?? '';
            $query = PaymentMethod::where('del_status', 'Live')
                    ->where('company_id', session('company.company_id'))
                    ->orderByRaw('COALESCE(sort_id, 999999) ASC')
                    ->orderBy('id', 'desc');
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('account_type', 'like', "%{$search}%");
                });
            }
            $recordsTotal = PaymentMethod::where('del_status', 'Live')
                    ->where('company_id', session('company.company_id'))
                    ->count();
            $filteredCount = $query->count();
            $payments = $query->orderByRaw('COALESCE(sort_id, 999999) ASC')
                          ->orderBy('id', 'desc')
                          ->skip($start)
                          ->take($length)
                          ->get();
            
            // Calculate the starting number for the current page
            $startingNumber = $filteredCount - $start;
            $transformedUsers = $payments->map(function ($payment, $index) use ($startingNumber) {
                return [
                    'id' => $startingNumber - $index, // Sequential number
                    'actual_id' => $payment->id,     // Keep actual ID
                    'name' => $payment->name,
                    'account_type' => $payment->account_type,
                    'status' => $payment->status,
                    'enable_in_online' => $payment->enable_in_online ?? 'No',
                    'current_balance' => formatAmount($payment->current_balance),
                    'is_deletable' => $payment->is_deletable,
                    'encrypted_id' => $payment->encrypted_id
                ];
            });
            
            return response()->json([
                'draw' => request()->draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $filteredCount,
                'data' => $transformedUsers
            ]);
        }
        return view('accounting::payment-method.index');
    }
    

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('accounting::payment-method.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validationRules = [
            'name' => ['required', 'string', 'max:55'],
            'description' => ['nullable', 'string', 'max:255'],
            'current_balance' => ['nullable', 'max:999999999999999'],
            'account_type' => ['required', 'string', 'max:55'],
            'status' => ['required', 'string', 'max:55'],
            'enable_in_online' => ['required', 'in:Yes,No'],
        ];
        $request->validate($validationRules);
        try {
            $storeData = [
                'name' => $request->name,
                'description' => $request->description,
                'current_balance' => $request->current_balance ?? 0,
                'account_type' => $request->account_type,
                'status' => $request->status,
                'enable_in_online' => $request->enable_in_online,
                'user_id' => Auth::user()->id,
                'company_id' => session('company.company_id'),
            ];
            
            $storeData['configuration'] = null;
            
            PaymentMethod::create($storeData);
            return redirect()->route('payment-method.index')
                ->with('success', 'Payment Method Created Successfully');
        } catch (\Exception $e) {
            return redirect()->route('payment-method.create')
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $decryptedId = decrypt($id);
        try {
            $data = [];
            $decryptedId = decrypt($id);
            $data['payment_method'] = PaymentMethod::findOrFail($decryptedId);
            return view('accounting::payment-method.create', $data);
        } catch (\Exception $e) {
            return redirect()->route('payment-method.index')
                ->with('error', 'Payment Method not found');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $decryptedId = decrypt($id);
        try {
            $validationRules = [
                'name' => ['required', 'string', 'max:55'],
                'description' => ['nullable', 'string', 'max:255'],
                'current_balance' => ['nullable', 'max:999999999999999'],
                'account_type' => ['required', 'string', 'max:55'],
                'status' => ['required', 'string', 'min:0'],
                'enable_in_online' => ['required', 'in:Yes,No'],
            ];
            $request->validate($validationRules);
            $paymentMethod = PaymentMethod::findOrFail($decryptedId);
            $updateData = [
                'name' => $request->name,
                'description' => $request->description,
                'current_balance' => $request->current_balance ?? 0,
                'account_type' => $request->account_type,
                'status' => $request->status,
                'enable_in_online' => $request->enable_in_online,
                'user_id' => Auth::user()->id,
                'company_id' => session('company.company_id'),
                'updated_at' => now()
            ];
            
            $updateData['configuration'] = null;
            
            $paymentMethod->update($updateData);
            return redirect()->route('payment-method.index')
                ->with('success', 'Payment Method Updated Successfully');
        } catch (\Exception $e) {
            return redirect()->route('payment-method.edit', encrypt($decryptedId))
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $decryptedId = decrypt($id);
        try {
            $payment_method = PaymentMethod::findOrFail($decryptedId);
            $payment_method->update(['del_status' => 'Deleted']);
            return redirect()->route('payment-method.index')
                ->with('success', 'Payment Method Deleted Successfully');
        } catch (\Exception $e) {
            return redirect()->route('payment-method.index')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Show sort payment method page
     */
    public function sortPaymentMethod()
    {
        try {
            $companyId = session('company.company_id');
            $paymentMethods = PaymentMethod::where('del_status', 'Live')
                ->where('company_id', $companyId)
                ->orderByRaw('COALESCE(sort_id, 999999) ASC')
                ->orderBy('id', 'ASC')
                ->get();
            
            return view('accounting::payment-method.sort-payment-method', compact('paymentMethods'));
        } catch (\Exception $e) {
            return redirect()->route('payment-method.index')
                ->with('error', 'Error loading sort page: ' . $e->getMessage());
        }
    }

    /**
     * Update payment method sort order
     */
    public function updateSortOrder()
    {
        try {
            $sortedIds = request()->input('sorted_ids', []);
            $companyId = session('company.company_id');
            
            if (empty($sortedIds)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No payment methods to sort'
                ], 400);
            }

            foreach ($sortedIds as $index => $paymentMethodId) {
                PaymentMethod::where('id', $paymentMethodId)
                    ->where('company_id', $companyId)
                    ->update(['sort_id' => $index + 1]);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Payment method order updated successfully.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
