<?php

namespace App\Http\Controllers;

use App\Http\Requests\TransactionRequest;
use App\Models\Transaction;
use App\Models\TransactionAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index(): JsonResponse
    {
        $perPage = min(
            max((int) config('api.per_page', 50), 1),
            max((int) config('api.max_per_page', 100), 1)
        );

        $transactions = Transaction::query()
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        $summaryRow = Transaction::query()
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense")
            ->selectRaw('COUNT(*) AS total_count')
            ->first();

        $totalIncome = (int) ($summaryRow->total_income ?? 0);
        $totalExpense = (int) ($summaryRow->total_expense ?? 0);

        return response()->json([
            'data' => $transactions->items(),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
                'from' => $transactions->firstItem(),
                'to' => $transactions->lastItem(),
            ],
            'links' => [
                'prev' => $transactions->previousPageUrl(),
                'next' => $transactions->nextPageUrl(),
            ],
            'summary' => [
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'balance' => $totalIncome - $totalExpense,
                'count' => (int) ($summaryRow->total_count ?? 0),
            ],
        ]);
    }

    public function store(TransactionRequest $request): JsonResponse
    {
        $transaction = DB::transaction(function () use ($request) {
            $transaction = Transaction::create($request->validated());

            TransactionAudit::create([
                'transaction_id' => $transaction->id,
                'action' => 'created',
                'old_values' => null,
                'new_values' => $transaction->toArray(),
                'ip_address' => $request->ip(),
            ]);

            return $transaction;
        });

        return response()->json([
            'data' => $transaction,
        ], 201);
    }

    public function show(Transaction $transaction): JsonResponse
    {
        return response()->json([
            'data' => $transaction,
        ]);
    }

    public function update(TransactionRequest $request, Transaction $transaction): JsonResponse
    {
        $transaction = DB::transaction(function () use ($request, $transaction) {
            $oldValues = $transaction->toArray();
            $transaction->update($request->validated());

            TransactionAudit::create([
                'transaction_id' => $transaction->id,
                'action' => 'updated',
                'old_values' => $oldValues,
                'new_values' => $transaction->fresh()->toArray(),
                'ip_address' => $request->ip(),
            ]);

            return $transaction->fresh();
        });

        return response()->json([
            'data' => $transaction,
        ]);
    }

    public function destroy(Request $request, Transaction $transaction): Response
    {
        DB::transaction(function () use ($request, $transaction) {
            TransactionAudit::create([
                'transaction_id' => $transaction->id,
                'action' => 'deleted',
                'old_values' => $transaction->toArray(),
                'new_values' => null,
                'ip_address' => $request->ip(),
            ]);

            $transaction->delete();
        });

        return response()->noContent();
    }
}
