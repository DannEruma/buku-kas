<?php

namespace App\Http\Controllers;

use App\Models\TransactionAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuditController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['nullable', Rule::in(['created', 'updated', 'deleted'])],
        ]);

        $perPage = min(
            max((int) config('api.per_page', 50), 1),
            max((int) config('api.max_per_page', 100), 1)
        );

        $audits = TransactionAudit::query()
            ->when(
                $validated['action'] ?? null,
                fn ($query, string $action) => $query->where('action', $action)
            )
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'data' => $audits->items(),
            'meta' => [
                'current_page' => $audits->currentPage(),
                'last_page' => $audits->lastPage(),
                'per_page' => $audits->perPage(),
                'total' => $audits->total(),
                'from' => $audits->firstItem(),
                'to' => $audits->lastItem(),
            ],
            'links' => [
                'prev' => $audits->previousPageUrl(),
                'next' => $audits->nextPageUrl(),
            ],
        ]);
    }
}
