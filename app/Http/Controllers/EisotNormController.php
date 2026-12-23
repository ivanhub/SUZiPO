<?php

namespace App\Http\Controllers;

use App\Models\EisotEmployeeNorm;
use App\Services\EisotPlanImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;

class EisotNormController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        $upper = 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lower = 'абвгдеёжзийклмнопрстуфхцчшщъыьэюяabcdefghijklmnopqrstuvwxyz';

        $query = EisotEmployeeNorm::query();

        if ($request->filled('search')) {
            $needle = mb_strtolower(trim($request->input('search')), 'UTF-8');
            $query->where(function ($q) use ($upper, $lower, $needle) {
                $q->whereRaw("TRANSLATE(CAST(fio AS TEXT), '{$upper}', '{$lower}') LIKE ?", ["%{$needle}%"])
                  ->orWhere('tab_number', 'LIKE', "%{$needle}%")
                  ->orWhere('workplace_id', 'LIKE', "%{$needle}%")
                  ->orWhereRaw("TRANSLATE(CAST(competence_name AS TEXT), '{$upper}', '{$lower}') LIKE ?", ["%{$needle}%"]);
            });
        }

        if ($request->input('only_eisot') === '1') {
            $query->where('requires_eisot', true);
        }

        if ($request->filled('sheet')) {
            $query->where('source_sheet', $request->input('sheet'));
        }

        $norms = $query->orderByDesc('requires_eisot')
            ->orderBy('fio')
            ->paginate($perPage)
            ->withQueryString();

        $sheets = EisotEmployeeNorm::select('source_sheet')
            ->whereNotNull('source_sheet')
            ->distinct()
            ->orderBy('source_sheet')
            ->pluck('source_sheet');

        $stats = [
            'total' => EisotEmployeeNorm::count(),
            'eisot' => EisotEmployeeNorm::where('requires_eisot', true)->count(),
        ];

        return view('eisot.norms.index', compact('norms', 'sheets', 'stats'));
    }

    public function uploadInit(Request $request, EisotPlanImportService $importService): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:102400',
        ]);

        $storedPath = $request->file('file')->store('temp_eisot');
        $fullPath = Storage::path($storedPath);
        $sheets = $importService->getSheetsList($fullPath);

        return response()->json([
            'success' => true,
            'token'   => $storedPath,
            'sheets'  => array_column($sheets, 'name'),
        ]);
    }

    public function importStep(Request $request, EisotPlanImportService $importService): JsonResponse
    {
        $request->validate([
            'token'       => 'required|string',
            'sheet_index' => 'required|integer|min:0',
            'truncate'    => 'nullable|boolean',
            'is_last'     => 'nullable|boolean',
        ]);

        $token = $request->input('token');
        if (!str_starts_with($token, 'temp_eisot/')) {
            abort(403);
        }

        $fullPath = Storage::path($token);
        if (!file_exists($fullPath)) {
            return response()->json(['message' => 'Временный файл не найден'], 404);
        }

        $res = $importService->importSingleSheet(
            $fullPath,
            (int) $request->input('sheet_index'),
            $request->boolean('truncate', false)
        );

        if ($request->boolean('is_last', false)) {
            @unlink($fullPath);
        }

        return response()->json([
            'success' => true,
            'result'  => $res,
        ]);
    }


    public function toggleEisot(int $id): JsonResponse
    {
        $norm = EisotEmployeeNorm::findOrFail($id);
        $norm->requires_eisot = !$norm->requires_eisot;
        $norm->save();

        return response()->json([
            'success'        => true,
            'requires_eisot' => $norm->requires_eisot,
        ]);
    }
}
