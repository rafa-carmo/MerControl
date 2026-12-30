<?php

namespace App\Http\Controllers;

use App\Models\CreditCardBill;
use App\Models\Expense;
use App\Models\FinancialFlow;
use App\Models\FinancialLaunch;
use App\Models\PaymentInstallment;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FinancialLaunchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, FinancialFlow $financialFlow)
    {

        $perPage = $request->input('perPage', 20);

        $query = FinancialLaunch::query();
        if ($financialFlow) {
            $query->where('financial_flow_id', $financialFlow->id);
        }


        $financialLaunches = $query->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

            foreach ($financialLaunches as $launch) {
                $month = Carbon::parse($launch->month);


                $totalRevenues = $launch->revenues()->sum('value');

                $nonCardExpenses = (float) $launch->expenses()
                    ->whereHas('paymentMethod', function ($query) {
                        $query->where('name', '<>', 'Cartão de Crédito');
                    })
                    ->sum('value');

                $cardInstallments = PaymentInstallment::whereHas('creditCardBill', function ($query) use ($month) {
                    $query->whereBetween('reference_date', [Carbon::parse($month->startOfMonth())->startOfDay(), Carbon::parse($month->endOfMonth())->endOfDay()]);
                })->with('expense')->get();

                if($cardInstallments->isNotEmpty()) {

                    $cardInstallments = $cardInstallments->sum(function ($installment) {
                        return $installment->installment_value;
                    });
                } else {
                    $cardInstallments = 0;
                }

                $totalExpenses = round($nonCardExpenses + $cardInstallments, 2);
                $monthNet = $totalRevenues - $totalExpenses; // saldo apenas do mês

                $launch->totalRevenues = $totalRevenues;
                $launch->totalExpenses = $totalExpenses;
                // preserve DB `net_worth` (saldo acumulado) and expose month difference separately
                $launch->month_net = $monthNet;
                $cardInstallments = 0;
            }


        return inertia('FinancialLanches/Index', [
            'financialLaunches' => $financialLaunches,
            'financial_flow_id' => $financialFlow ? $financialFlow->id : null,
            'totalRevenues' => $financialLaunches->sum('totalRevenues'),
            'totalExpenses' => $financialLaunches->sum('totalExpenses'),
            'netWorth' => $financialLaunches->sum('net_worth'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request, FinancialFlow $financialFlow)
    {
        $financial_flow_id = $financialFlow ? $financialFlow->id : null;
        return inertia('FinancialLanches/Create', [
            'financial_flow_id' => $financial_flow_id,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, FinancialFlow $financialFlow)
    {
        $request->validate([
            'month' => 'required|date_format:Y-m',
        ]);



        $month = Carbon::createFromFormat('Y-m-d', "{$request->month}-01")->toDateString();


        FinancialLaunch::create([
            'month' => $month,
            'financial_flow_id' => $financialFlow->id,
        ]);


        return to_route('financial-launches.index', ['financial_flow' => $financialFlow->id])->with('success', 'Financial Launch created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(FinancialLaunch $financialLaunch)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(FinancialFlow $financialFlow, FinancialLaunch $financialLaunch)
    {

        return inertia('FinancialLanches/Edit', [
            'financialLaunch' => $financialLaunch,
            'financial_flow_id' => $financialFlow->id,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, FinancialLaunch $financialLaunch)
    {
        $request->validate([
            'month' => 'required|date_format:Y-m',
        ]);

        $month = Carbon::createFromFormat('Y-m-d', "{$request->month}-01")->toDateString();


        $financialLaunch->update([
            'month' => $month,
        ]);

        return to_route('financial-launches.index', ['financial_flow_id' => $financialLaunch->financial_flow_id])->with('success', 'Financial Launch updated successfully.');

    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, FinancialFlow $financialFlow, FinancialLaunch $financialLaunch)
    {
      try {

            if ($financialLaunch->revenues()->exists() || $financialLaunch->expenses()->exists()) {
                $message = 'Cannot delete Financial Launch with associated Revenues or Expenses.';
                if ($request->wantsJson()) {
                    return response()->json(['message' => $message], 409);
                }
                return redirect()->back()->with('error', $message);
            }

            $financialLaunch->delete();

            $message = 'Financial Launch     deleted successfully.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $message], 200);
            }

            return to_route('financial-launches.index', ['financial_flow_id' => $financialLaunch->financial_flow_id])->with('success', $message);
        } catch (\Throwable $e) {
            $msg = $e->getMessage() ?: 'Delete failed.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 500);
            }
            return redirect()->back()->with('error', $msg);
        }
    }
}
