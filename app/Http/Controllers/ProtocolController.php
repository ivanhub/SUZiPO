<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\UcExtReport;
use App\Models\AppProtocol;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Support\Str;
use \Maatwebsite\Excel\Facades\Excel;

class ProtocolController extends Controller
{
    public function index(Request $request)
    {
        // $query = AppProtocol::with([
        //     'demand.course',
        //     'demand.provider',
        //     'demand.profession',
        //     'demand.teacher',
        //     'demand.audience',
        //     'demand.curator',
        //     'editor'
        // ]);

        $query = AppProtocol::query()
            ->whereNull('parent_protocol_id');

        $statusMap = config('protocols.map');

        $activeTab = $request->input('activeTab');

        if ((!$activeTab || $activeTab === 'all') && $request->filled('status')) {
            $statusKey = mb_strtolower(trim($request->input('status')));
            $activeTab = $statusMap[$statusKey] ?? $statusKey;
        }

        if ($activeTab !== null && $activeTab !== '' && $activeTab !== 'all') {
            $query->where('prot_status', $activeTab);
        }


        if ($request->filled('searchId')) {
            $query->where('prot_id', $request->searchId);
        }

        if ($request->filled('searchStatus')) {
            $statusSearch = mb_strtolower(trim($request->searchStatus));
            $query->where(function ($q) use ($statusSearch) {
                $q->whereRaw('CAST(prot_status AS TEXT) ILIKE ?', ["%{$statusSearch}%"]);
                if (str_contains('в работе', $statusSearch) || str_contains('актив', $statusSearch)) {
                    $q->orWhere('prot_status', 1);
                } elseif (str_contains('черновик', $statusSearch)) {
                    $q->orWhere('prot_status', 0);
                } elseif (str_contains('завершен', $statusSearch) || str_contains('завершён', $statusSearch)) {
                    $q->orWhere('prot_status', 4);
                }
            });
        }

        if ($request->filled('searchProtNum')) {
            $this->whereCyrillicLike($query, 'prot_num', $request->searchProtNum);
        }

        if ($request->filled('searchEditor')) {
            $query->whereHas('editor', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'name', $request->searchEditor);
            });
        }

        if ($request->filled('searchCourse')) {
            $query->whereHas('demand.course', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'course', $request->searchCourse);
            });
        }

        if ($request->filled('searchDemNum')) {
            $query->whereHas('demand', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'req_number', $request->searchDemNum);
            });
        }

        if ($request->filled('searchQual')) {
            $query->whereHas('demand.profession', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'profession', $request->searchQual);
            });
        }

        if ($request->filled('searchTeacher')) {
            $query->whereHas('demand.teacher', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'fio', $request->searchTeacher);
            });
        }

        if ($request->filled('searchClassroom')) {
            $query->whereHas('demand.audience', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'number', $request->searchClassroom);
            });
        }

        if ($request->filled('searchCurator')) {
            $query->whereHas('demand.curator', function ($q) use ($request) {
                $this->whereCyrillicLike($q, 'fio', $request->searchCurator);
            });
        }

        $perPage = (int)$request->input('per_page', 10);
        if (!in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $protocols = $query->orderByDesc('prot_id')
            ->paginate($perPage)
            ->withQueryString();


        $totalCount = AppProtocol::whereNull('parent_protocol_id')->count();

        $counts = AppProtocol::whereNull('parent_protocol_id')
            ->select('prot_status', DB::raw('count(*) as total'))
            ->groupBy('prot_status')
            ->pluck('total', 'prot_status')
            ->toArray();

        $popupTeachers = \App\Models\RequestsTeachers::orderBy('fio')->get();
        $popupLearningTypes = \App\Models\RequestsLearningType::orderBy('name')->get();

        $allPopupProtocols = AppProtocol::with('demand')
            ->orderByDesc('prot_id')
            ->get();

        $jsonProtocols = $allPopupProtocols->map(function ($p) {
            return [
                'prot_id' => $p->prot_id,
                'prot_num' => $p->prot_num,
                'prot_status' => $p->prot_status,
                'teacher_id' => $p->demand?->teacher_id ?? null,
                'learning_type_id' => $p->demand?->learning_type_id ?? null,
                'date_end' => $p->date_end ? \Carbon\Carbon::parse($p->date_end)->format('Y-m-d') : null,
            ];
        })->values()->toArray();


        return view('protocols.index', compact('protocols', 'totalCount', 'counts', 'popupTeachers', 'popupLearningTypes', 'jsonProtocols'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'group_num'      => 'required|string|max:50',  // Номер группы
            'order_num'      => 'nullable|string|max:100', // Номер приказа
            'order_date'     => 'nullable|date',           // Дата приказа
            'prot_date'      => 'nullable|date',           // Дата формирования
            'flagapproved'   => 'required|integer',        // Состояние/статус протокола
            'Cost'           => 'nullable|numeric',        // Цена за человека
            'costvat'        => 'nullable|numeric',        // НДС%
            'theoryhours'    => 'nullable|integer',        // Часы теории
            'practicehours'  => 'nullable|integer',        // Часы практики
            'hoursbyprogram' => 'nullable|integer',        // Часы по программе
            'typedoc_id'     => 'nullable|string|max:100', // Тип документа
        ]);

        $protocol = AppProtocol::findOrFail($id);

        $protocol->prot_num        = $request->input('group_num');
        $protocol->group_num       = $request->input('group_num');
        $protocol->order_num       = $request->input('order_num');
        $protocol->order_date      = $request->input('order_date');
        $protocol->prot_date       = $request->input('prot_date') ?? now()->format('Y-m-d');
        $protocol->prot_status     = $request->input('flagapproved');

        $protocol->Cost            = $request->input('Cost');
        $protocol->costvat         = $request->input('costvat');
        $protocol->theoryhours     = $request->input('theoryhours');
        $protocol->practicehours   = $request->input('practicehours');
        $protocol->hoursbyprogram  = $request->input('hoursbyprogram');
        $protocol->typedoc_id      = $request->input('typedoc_id');

        $protocol->id_user_edit    = auth()->id() ?? 1;
        $protocol->date_edit       = now();

        $protocol->save();

        return redirect()->route('protocols.index')->with('success', 'Протокол успешно обновлен!');
    }

    public function createReport($id)
    {
        $protocol = \App\Models\AppProtocol::with([
            'demand.course',
            'demand.provider',
            'demand.teacher',
            'demand.curator',
            'demand.profession',
            'demand.audience',
            'demand.educationType',
            'demand.learningType',
            'demand.employees' => function ($q) {
                $q->orderBy('created_at')->orderBy('id');
            },
        ])->findOrFail($id);

        // Если это дочерний протокол ЕИСОТ — подтягиваем заявку от родительского Основного протокола
        $effectiveDemand = $protocol->demand;
        if (!$effectiveDemand && $protocol->parent_protocol_id) {
            $parentProto = \App\Models\AppProtocol::with([
                'demand.course',
                'demand.provider',
                'demand.teacher',
                'demand.curator',
                'demand.profession',
                'demand.audience',
                'demand.educationType',
                'demand.learningType',
                'demand.employees',
            ])->find($protocol->parent_protocol_id);

            $effectiveDemand = $parentProto?->demand;
            if ($effectiveDemand) {
                $protocol->setRelation('demand', $effectiveDemand);
            }
        }
        

        // Для дочернего протокола оставляем только тех слушателей, которые привязаны именно к нему в uc_ext_studentsprotocol
        if ($protocol->parent_protocol_id && $protocol->demand) {
            $childStudentIds = DB::table('uc_ext_studentsprotocol')
                ->where('id_protocol', $protocol->prot_id)
                ->pluck('id_students')
                ->toArray();

            $filteredEmployees = $protocol->demand->employees->filter(function ($emp) use ($childStudentIds) {
                $stId = $this->findOrCreateUcStudent($emp);
                return in_array($stId, $childStudentIds, true);
            })->values();

            $protocol->demand->setRelation('employees', $filteredEmployees);
        }

        // Если это Основной протокол ЕИСОТ — загружаем его дочерние протоколы и статусы сдачи слушателей
        $protocolEmployees = collect($protocol->demand?->employees ?? [])->values();

        // Если это Основной протокол ЕИСОТ — загружаем его дочерние протоколы и статусы сдачи слушателей
        $childProtocols = collect();
        $eisotProgress = [];
        if ($protocol->is_main) {
            $childProtocols = AppProtocol::where('parent_protocol_id', $protocol->prot_id)
                ->orderBy('prot_id')
                ->get();

            $childIds = $childProtocols->pluck('prot_id');
            $childRows = $childIds->isNotEmpty()
                ? DB::table('uc_ext_studentsprotocol')->whereIn('id_protocol', $childIds)->get()->groupBy('id_students')
                : collect();

            $childMap = $childProtocols->keyBy('prot_id');

            foreach ($protocolEmployees as $emp) {
                $stId = $this->findOrCreateUcStudent($emp);
                $rowsForSt = $childRows->get($stId, collect());
                $passedRow = $rowsForSt->first(function ($r) {
                    $m = mb_strtolower(trim((string) ($r->markitog ?? '')));
                    return in_array($m, ['удовлетворительно', 'удовл', 'зачет', 'зачтено', 'сдал']) || $r->flagpassed === 'сдал';
                }) ?? $rowsForSt->first();

                $childObj = $passedRow ? $childMap->get($passedRow->id_protocol) : null;
                $eisotProgress[$emp->id] = [
                    'in_child'       => (bool) $passedRow,
                    'child_protocol' => $childObj,
                    'regnumber'      => $passedRow?->regnumber ?? $passedRow?->documentnumber ?? null,
                    'mark'           => $passedRow?->markitog ?? null,
                    'passed_date'    => $passedRow?->enddatefact ?? $childObj?->date_end ?? null,
                ];
            }
        }

        $matrixNum = $protocol->demand?->matrix_num;
        $learningTypeName = $protocol->demand?->educationType?->name ?? 'курсы';

        $refCurators = DB::table('ref_curators')
            ->orderBy('fio')
            ->get();

        $audiences = \App\Models\RequestsAudience::orderBy('number')->get();
        $refCurators = DB::table('ref_curators')->orderBy('fio')->get();
        $teachers = \App\Models\RequestsTeachers::orderBy('fio')->get();
        $report = \App\Models\UcExtReport::where('id_protocol', $id)->first();

        $rawSavedResults = DB::table('uc_ext_studentsprotocol')
            ->where('id_protocol', $id)
            ->get();

        $savedResults = collect();
        foreach ($rawSavedResults as $row) {
            $studentInfo = \Illuminate\Support\Facades\DB::table('uc_ext_students')
                ->where('id_student', $row->id_students)
                ->first();

            $key = null;

            if ($studentInfo && !empty($studentInfo->snils)) {
                $key = preg_replace('/[^0-9]/', '', $studentInfo->snils);
            }
            if (empty($key) && $studentInfo && !empty($studentInfo->personnelnumber)) {
                $key = (string)$studentInfo->personnelnumber;
            }
            if (empty($key)) {
                $matchedEmp = $protocol->demand?->employees->first(function ($emp) use ($row) {
                    $fio = trim(($emp->last_name ?? '') . ' ' . ($emp->first_name ?? '') . ' ' . ($emp->middle_name ?? ''));
                    return trim($fio) === trim($row->fiofact);
                });

                $key = $matchedEmp ? (string)$matchedEmp->id : (string)$row->id_students;
            }
            if (!empty($key)) {
                $savedResults->put($key, $row);
            }
        }

        $allComissionMembers = \App\Models\ComissionMember::orderBy('fio')->get();
        $currentComission = DB::table('uc_ext_commissionprotocol')->where('id_protocol', $id)->get();
        $tabNumbers = $protocol->demand?->employees->pluck('tab_number')->filter()->toArray() ?? [];

        $sapUsers = DB::table('all_users_sap')
            ->whereIn('tab_number', $tabNumbers)
            ->get()
            ->keyBy('tab_number');

        // =========================================================================
        // АВТОМАТИЧЕСКИЙ ПОДБОР ЧАСОВ ИЗ МАТРИЦ (ПО, ДПО, КУРСЫ, ОТ)
        // =========================================================================
        $matrixHours = [
            'program_hours'  => 0,
            'theory_hours'   => 0,
            'prod_hours'     => 0,
            'practice_hours' => 0,
            'self_hours'     => 0,
            'matched_source' => null,
        ];

        try {
            $tableMap = [
                1 => 'matrix_dpo',
                2 => 'matrix_po',
                3 => 'matrix_courses',
                4 => 'matrix_ot',
            ];

            $targetTable = $tableMap[(int)$matrixNum] ?? null;

            // Резервное определение таблицы по тексту вида обучения, если matrix_num не задан
            if (!$targetTable) {
                $typeLower = mb_strtolower($learningTypeName);
                if (str_contains($typeLower, 'дпо') || str_contains($typeLower, 'дополнительн')) {
                    $targetTable = 'matrix_dpo';
                } elseif (str_contains($typeLower, 'профессиональн') || $typeLower === 'по') {
                    $targetTable = 'matrix_po';
                } elseif (str_contains($typeLower, 'охрана труда') || $typeLower === 'от') {
                    $targetTable = 'matrix_ot';
                } else {
                    $targetTable = 'matrix_courses';
                }
            }

            if ($targetTable && \Illuminate\Support\Facades\Schema::hasTable($targetTable)) {
                $courseObj     = $protocol->demand?->course;
                $professionObj = $protocol->demand?->profession;
                $searchCode    = trim((string)($courseObj?->code ?? $professionObj?->code ?? ''));
                $searchName    = trim((string)($courseObj?->course ?? $courseObj?->name ?? $professionObj?->name ?? ''));
                $searchForm    = trim((string)($protocol->demand?->learningType?->name ?? ''));

                $query = DB::table($targetTable);

                if ($searchCode !== '') {
                    $query->where('code', $searchCode);
                } elseif ($searchName !== '') {
                    $tableCols = \Illuminate\Support\Facades\Schema::getColumnListing($targetTable);
                    $query->where(function ($q) use ($searchName, $tableCols) {
                        $q->where('full_name', 'ILIKE', "%{$searchName}%");
                        if (in_array('program_name', $tableCols)) {
                            $q->orWhere('program_name', 'ILIKE', "%{$searchName}%");
                        }
                        if (in_array('profession_name', $tableCols)) {
                            $q->orWhere('profession_name', 'ILIKE', "%{$searchName}%");
                        }
                    });
                } else {
                    $query->whereRaw('1 = 0');
                }

                $candidates = $query->get();

                if ($candidates->isNotEmpty()) {
                    // Если у шифра несколько вариантов (очная/заочная), ищем совпадение по форме обучения
                    $matchedRow = null;
                    if ($searchForm !== '' && $candidates->count() > 1) {
                        $formLower = mb_strtolower($searchForm);
                        $matchedRow = $candidates->first(function ($row) use ($formLower) {
                            return str_contains(mb_strtolower((string)($row->study_form ?? '')), $formLower);
                        });
                    }
                    $matchedRow = $matchedRow ?? $candidates->first();

                    // Маппим колонки в зависимости от структуры таблицы матрицы
                    $matrixHours = [
                        'program_hours'  => (int)round((float)($matchedRow->hours ?? $matchedRow->total_hours ?? 0)),
                        'theory_hours'   => (int)round((float)($matchedRow->theory_hours ?? $matchedRow->theoretical_hours ?? $matchedRow->fulltime_theoretical_hours ?? 0)),
                        'prod_hours'     => (int)round((float)($matchedRow->practical_hours ?? $matchedRow->industrial_practice_hours ?? 0)),
                        'practice_hours' => (int)round((float)(in_array($targetTable, ['matrix_dpo', 'matrix_ot']) ? ($matchedRow->practical_hours ?? 0) : ($matchedRow->practice_hours ?? 0))),
                        'self_hours'     => (int)round((float)($matchedRow->self_study_hours ?? $matchedRow->distance_theoretical_hours ?? 0)),
                        'matched_source' => "{$targetTable} (ID: {$matchedRow->id}, Шифр: {$matchedRow->code})",
                    ];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Ошибка подбора часов из матрицы для протокола #{$id}: " . $e->getMessage());
        }

        return view('protocols.report.create', compact(
            'protocol',
            'learningTypeName',
            'audiences',
            'teachers',
            'refCurators',
            'report',
            'matrixNum',
            'matrixHours',
            'allComissionMembers',
            'currentComission',
            'savedResults',
            'sapUsers',
            'childProtocols',
            'eisotProgress',
            'protocolEmployees'
        ));
    }

    public function storeReport(Request $request)
    {
        $validated = $request->validate([
            'id_protocol' => 'required',
            'order_num' => 'nullable|string|max:255',
            'audience_id' => 'nullable|string',
            'curator_id' => 'nullable|string',
        ]);

        $protocol = \App\Models\AppProtocol::with('demand.employees', 'parentProtocol.demand.employees')->findOrFail($request->id_protocol);
        $employees = collect($protocol->demand?->employees ?? []);
        $rawResults = $request->input('results', []);
        $inputResults = [];


        if ($protocol->is_main) {
            $allEmployees = collect($protocol->effective_demand?->employees ?? [])->values();
            $resultsInput = $request->input('results', []);

            DB::transaction(function () use ($protocol, $request, $allEmployees, $resultsInput) {
                $protocol->update([
                    'prot_date'    => $request->input('prot_date') ?: $protocol->prot_date,
                    'order_num'    => $request->input('order_num') ?: $protocol->order_num,
                    'order_date'   => $request->input('order_date') ?: $protocol->order_date,
                    'date_start'   => $request->input('start_date_fact') ?: $protocol->date_start,
                    'date_end'     => $request->input('prot_date') ?: $protocol->date_end,
                    'date_edit'    => now(),
                    'id_user_edit' => auth()->id() ?? 1,
                ]);

                DB::table('uc_ext_studentsprotocol')->where('id_protocol', $protocol->prot_id)->delete();

                foreach ($allEmployees as $index => $employee) {
                    $orderNumber = $index + 1;
                    $rowInput = $resultsInput[$employee->id] ?? [];
                    $isNoShow = !empty($rowInput['no_show']) || (($rowInput['status'] ?? '') === 'неявка');

                    $markText = $isNoShow ? 'неявка' : 'Требуется проверка знаний в ЕИСОТ';
                    $idStudents = $this->findOrCreateUcStudent($employee);
                    $fioFact = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''))
                        ?: ($employee->fio ?? $employee->name ?? '—');

                    DB::table('uc_ext_studentsprotocol')->insert([
                        'id_studentprotocol' => (string) Str::uuid(),
                        'id_protocol'        => $protocol->prot_id,
                        'id_students'        => $idStudents,
                        'markitog'           => $markText,
                        'status'             => $markText,
                        'begindatefact'      => $request->input('start_date_fact') ?: $protocol->date_start,
                        'enddatefact'        => $request->input('prot_date') ?: $protocol->date_end,
                        'counthourfact'      => (float) ($request->input('program_hours') ?? 8),
                        'flagpassed'         => $isNoShow ? 'неявка' : 'ЕИСОТ',
                        'fiofact'            => $fioFact,
                        'stafffact'          => $employee->position ?? '—',
                        'departfact'         => $employee->level_4_name ?? $employee->department ?? '—',
                        'namecompanyfact'    => $employee->level_3_name ?? $employee->company ?? '—',
                        'gradefact'          => $employee->rank ?? null,
                    ]);

                    // $childProtNum = "{$protocol->prot_num}/{$orderNumber}";
                    if (str_contains((string) $protocol->prot_num, '-')) {
                        [$numPart, $prefixPart] = explode('-', (string) $protocol->prot_num, 2);
                        $childProtNum = "{$numPart}/{$orderNumber}-{$prefixPart}";
                    } else {
                        $childProtNum = "{$protocol->prot_num}/{$orderNumber}";
                    }

                    $existingChild = AppProtocol::where('parent_protocol_id', $protocol->prot_id)
                        ->where('prot_num', $childProtNum)
                        ->first();

                    if ($isNoShow) {
                        if ($existingChild) {
                            DB::table('uc_ext_studentsprotocol')->where('id_protocol', $existingChild->prot_id)->delete();
                            $existingChild->delete();
                        }
                        continue;
                    }

                    if (!$existingChild) {
                        $child = AppProtocol::create([
                            'prot_num'           => $childProtNum,
                            'group_num'          => $childProtNum,
                            'prot_status'        => 1,
                            'prot_date'          => $request->input('prot_date') ?: $protocol->date_end ?? now(),
                            'date_start'         => $request->input('start_date_fact') ?: $protocol->date_start ?? now(),
                            'date_end'           => $request->input('prot_date') ?: $protocol->date_end ?? now(),
                            'order_num'          => $request->input('order_num') ?: $protocol->order_num,
                            'order_date'         => $request->input('order_date') ?: $protocol->order_date,
                            'id_user_create'     => auth()->id() ?? 1,
                            'date_edit'          => now(),
                            'id_user_edit'       => auth()->id() ?? 1,
                            'row_version'        => 1,
                            'is_eisot'           => true,
                            'is_main'            => false,
                            'parent_protocol_id' => $protocol->prot_id,
                        ]);

                        DB::table('uc_ext_studentsprotocol')->insert([
                            'id_studentprotocol' => (string) Str::uuid(),
                            'id_protocol'        => $child->prot_id,
                            'id_students'        => $idStudents,
                            'markitog'           => 'удовлетворительно',
                            'status'             => 'удовлетворительно',
                            'begindatefact'      => $child->date_start,
                            'enddatefact'        => $child->date_end,
                            'counthourfact'      => (float) ($request->input('program_hours') ?? 8),
                            'flagpassed'         => 'сдал',
                            'fiofact'            => $fioFact,
                            'stafffact'          => $employee->position ?? '—',
                            'departfact'         => $employee->level_4_name ?? $employee->department ?? '—',
                            'namecompanyfact'    => $employee->level_3_name ?? $employee->company ?? '—',
                            'gradefact'          => $employee->rank ?? null,
                        ]);
                    }
                }
            });

            return redirect()
                ->route('protocols.report.create', $protocol->prot_id)
                ->with('success', 'Основной протокол сохранён. Дочерние протоколы ЕИСОТ сформированы согласно списку.');
        }

        if (!$protocol->demand && $protocol->parentProtocol?->demand) {
            $protocol->setRelation('demand', $protocol->parentProtocol->demand);
        }

        $employees = collect($protocol->demand?->employees ?? []);

        if ($protocol->parent_protocol_id) {
            $childStudentIds = DB::table('uc_ext_studentsprotocol')
                ->where('id_protocol', $protocol->prot_id)
                ->pluck('id_students')
                ->toArray();

            $employees = $employees->filter(function ($emp) use ($childStudentIds) {
                return in_array($this->findOrCreateUcStudent($emp), $childStudentIds, true);
            })->values();
        }


        foreach ($rawResults as $key => $values) {
            $targetId = null;
            if (is_numeric($key)) {
                $targetId = (int)$key;
            } elseif (is_string($key) && str_contains($key, '"id":')) {
                $decoded = json_decode($key, true);
                if (isset($decoded['id'])) {
                    $targetId = (int)$decoded['id'];
                }
            }

            if ($targetId && is_array($values)) {
                $inputResults[$targetId] = array_merge($inputResults[$targetId] ?? [], $values);
            }
        }

        $noShowCount = 0;
        $noPassedCount = 0;
        $programHours = (int)($request->input('program_hours') ?? $protocol->program_hours ?? 0);

        $cleanSnils = function ($value) {
            return !empty($value) ? preg_replace('/[^0-9]/', '', $value) : null;
        };

        foreach ($employees as $employee) {
            $empId = $employee->id;
            $personnelNumber = $employee->tab_number ?? null;
            $empSnilsRaw     = $employee->pfr_certificate ?? null;
            $empSnilsClean   = $cleanSnils($empSnilsRaw);

            $fioFact = trim($employee->last_name ?? $employee->fio ?? $employee->name ?? '');
            if (!empty($employee->first_name)) {
                $fioFact = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''));
            }

            $birthDate = $employee->birth_date ?? null;
            $idStudents = null;

            // поиск по СНИЛС
            if (!empty($empSnilsClean)) {
                $oldStudent = DB::table('uc_ext_students')
                    ->whereNotNull('snils')
                    ->whereRaw("regexp_replace(snils, '[^0-9]', '', 'g') = ?", [$empSnilsClean])
                    ->first();

                if ($oldStudent) {
                    $idStudents = $oldStudent->id_student;
                }
            }

            // поиск по табельному
            if (!$idStudents && !empty($personnelNumber)) {
                $oldStudent = DB::table('uc_ext_students')
                    ->where('personnelnumber', (string)$personnelNumber)
                    ->first();

                if ($oldStudent) {
                    $idStudents = $oldStudent->id_student;
                }
            }

            if (!$idStudents && !empty($fioFact)) {
                $oldStudent = DB::table('uc_ext_students')->where('fullname', 'LIKE', "%{$fioFact}%")->first();
                if ($oldStudent) {
                    $idStudents = $oldStudent->id_student;
                }
            }

            if (!$idStudents) {
                $idStudents = (string) \Illuminate\Support\Str::uuid();

                DB::table('uc_ext_students')->insert([
                    'id_student'      => $idStudents,
                    'personnelnumber' => $personnelNumber,
                    'fullname'        => $fioFact,
                    'dateofbirth'     => $birthDate,
                    'snils'           => $empSnilsRaw,
                    'gender'          => $employee->gender ?? null,
                    'staff'           => $employee->position ?? 'Внешний слушатель',
                    'department'      => $employee->department ?? '—',
                    'namecompany'     => $employee->company ?? 'Сторонняя организация',
                ]);
            }

            $statusInput   = $inputResults[$empId]['status'] ?? 'зачет';
            $practiceMark  = !empty($inputResults[$empId]['practice_mark']) ? $inputResults[$empId]['practice_mark'] : null;
            $assignedRank  = !empty($inputResults[$empId]['assigned_rank']) ? $inputResults[$empId]['assigned_rank'] : null;
            $testResult    = !empty($inputResults[$empId]['test_result']) ? $inputResults[$empId]['test_result'] : null;
            $eisotNum      = !empty($inputResults[$empId]['eisot_num']) ? $inputResults[$empId]['eisot_num'] : null;
            $startFact     = !empty($inputResults[$empId]['start_fact']) ? $inputResults[$empId]['start_fact'] : $protocol->date_start;
            $endFact       = !empty($inputResults[$empId]['end_fact']) ? $inputResults[$empId]['end_fact'] : $protocol->date_end;
            $hoursFact     = isset($inputResults[$empId]['hours_fact']) ? (int)$inputResults[$empId]['hours_fact'] : $programHours;

            if ($statusInput === 'неявка' && $programHours > 0 && $hoursFact >= $programHours) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', "Ошибка по слушателю {$fioFact}: при неявке фактически пройденные часы ({$hoursFact} ч.) должны быть строго меньше часов по программе ({$programHours} ч.).");
            }

            if ($hoursFact === 0 || $statusInput === 'неявка') {
                $noShowCount++;
                $noPassedCount++;
                $flagPassed = 'неявка';
            } elseif ($statusInput === 'неудовлетворительно' || $statusInput === 'незачет' || $hoursFact < $programHours) {
                $noPassedCount++;
                $flagPassed = 'не сдал';
            } else {
                $flagPassed = 'сдал';
            }

            $regNumber = is_numeric($eisotNum) ? (int)$eisotNum : null;
            $docNumber = !is_numeric($eisotNum) ? $eisotNum : null;

            $finalStaff = $currentData['assigned_staff'] ?? ($employee->position ?? '—');
            $existing = DB::table('uc_ext_studentsprotocol')
                ->where('id_protocol', $protocol->prot_id)
                ->where('id_students', $idStudents)
                ->first();

            if ($existing) {
                DB::table('uc_ext_studentsprotocol')
                    ->where('id_studentprotocol', $existing->id_studentprotocol)
                    ->update([
                        'markitog'        => $statusInput,
                        'status'          => $statusInput,
                        'markpractic'     => $practiceMark,
                        'assignedgrade'   => $assignedRank,
                        'resulttest'      => $testResult,
                        'regnumber'       => $regNumber,
                        'documentnumber'  => $docNumber,
                        'begindatefact'   => $startFact,
                        'enddatefact'     => $endFact,
                        'counthourfact'   => (float)$hoursFact,
                        'flagpassed'      => $flagPassed,
                        'fiofact'         => $fioFact,
                        'stafffact'       => $finalStaff,
                        'departfact'      => $employee->department ?? '—',
                        'namecompanyfact' => $employee->company ?? '—',
                        'gradefact'       => $employee->rank ?? null,
                    ]);
            } else {
                DB::table('uc_ext_studentsprotocol')->insert([
                    'id_studentprotocol' => (string) Str::uuid(),
                    'id_protocol'       => $protocol->prot_id,
                    'id_students'       => $idStudents,
                    'markitog'          => $statusInput,
                    'status'            => $statusInput,
                    'markpractic'       => $practiceMark,
                    'assignedgrade'     => $assignedRank,
                    'resulttest'        => $testResult,
                    'regnumber'         => $regNumber,
                    'documentnumber'    => $docNumber,
                    'begindatefact'     => $startFact,
                    'enddatefact'       => $endFact,
                    'counthourfact'     => (float)$hoursFact,
                    'flagpassed'        => $flagPassed,
                    'fiofact'           => $fioFact,
                    'stafffact'         => $finalStaff,
                    'departfact'        => $employee->department ?? '—',
                    'namecompanyfact'   => $employee->company ?? '—',
                    'gradefact'         => $employee->rank ?? null,
                ]);
            }
        }

        $totalWorkers = $employees->count();
        $showCount    = $totalWorkers - $noShowCount; // явки = всего - неявки
        $passedCount  = $totalWorkers - $noPassedCount; // сдали = всего - не сдало

        $reportData = [
            'id_protocol'     => $protocol->prot_id,
            'specialist'      => $request->input('user_oo_fio') ?? auth()->user()->name ?? 'Специалист ООО',
            'numbergroup'     => $protocol->prot_num,

            'countworker'     => $employees->where('position', 'Рабочий')->count(),
            'countleader'     => $employees->where('position', 'Руководитель')->count(),
            'countspecialist' => $employees->where('position', 'Специалист')->count(),

            'Show'            => $showCount,
            'noshow'          => $noShowCount,
            'passed'          => $passedCount,
            'nopassed'        => $noPassedCount,

            'fulltime'        => str_contains(mb_strtolower($protocol->demand?->education_form), 'очн') ? $employees->count() : 0,
            'distance'        => str_contains(mb_strtolower($protocol->demand?->education_form), 'дист') ? $employees->count() : 0,

            'countwoman'      => $employees->where('gender', 'Ж')->count(),
            'countman'        => $employees->where('gender', 'М')->count(),

            'countung'        => $employees->where('company_type', 'РН-ЮНГ')->count(),
            'countservise'    => $employees->where('company_type', 'Сервис')->count(),
            'countothercomp'  => $employees->where('company_type', 'Прочие')->count(),
            'countcash'       => $employees->where('company_type', 'Наличные')->count(),

            'teacher1'        => $protocol->demand?->teacher?->fio ?? '—',
            'specialistuc'    => $protocol->demand?->curator?->fio ?? '—',
            'curatorurp'      => $protocol->demand?->curator?->fio ?? '—',
            'audiencenumber'  => $request->input('audience_id') ?? '—',
        ];

        UcExtReport::updateOrCreate(
            ['id_protocol' => $protocol->prot_id],
            array_merge(['id_report' => (string) Str::uuid()], $reportData)
        );

        $protDate = $request->input('prot_date') ?: ($protocol->prot_date ?? $protocol->date_end);
        $startFact = !empty($inputResults[$empId]['start_fact'])
            ? $inputResults[$empId]['start_fact']
            : ($request->input('start_date_fact') ?: $protocol->date_start);
        $endFact = !empty($inputResults[$empId]['end_fact'])
            ? $inputResults[$empId]['end_fact']
            : $protDate;

       
        \App\Models\AppProtocol::where('prot_id', $protocol->prot_id)->update([
            'order_num'    => $request->input('order_num') ?: $protocol->order_num,
            'order_date'   => $request->input('order_date') ?: $protocol->order_date,
            // 'prot_date'    => $request->input('prot_date') ?: $protocol->prot_date,
            'prot_date'    => $protDate,
            'date_start'   => $request->input('start_date_fact') ?: $protocol->date_start,
            // 'date_end'     => $request->input('prot_date') ?: $protocol->date_end,
            'date_end'     => $protDate,
            'date_edit'    => now(),
            'id_user_edit' => auth()->id() ?? 1,
            'group_num'    => $protocol->prot_num,
            'dem_id'       => $protocol->demand?->dem_id ?? $protocol->dem_id,
        ]);

        

        \App\Models\UcExtCommissionprotocol::where('id_protocol', $protocol->prot_id)->delete();

        // =========================================================================
        // АВТОМАТИЧЕСКИЙ ПЕРЕСЧЕТ ИТОГОВ ОБУЧЕНИЯ ДЛЯ ТАБЛИЦЫ uc_ext_report
        // =========================================================================
        try {
            $allSavedStudents = DB::table('uc_ext_studentsprotocol')
                ->where('id_protocol', $protocol->prot_id)
                ->get();

            $appearedCount = $allSavedStudents->filter(function ($row) {
                $mark = mb_strtolower(trim((string)($row->markitog ?? '')));
                return $mark !== '' && !str_contains($mark, 'неяв');
            })->count();

            $passedCount = $allSavedStudents->filter(function ($row) {
                $mark = mb_strtolower(trim((string)($row->markitog ?? '')));
                if ($mark === '' || str_contains($mark, 'неяв') || str_contains($mark, 'незач') || str_contains($mark, 'не зач') || str_contains($mark, 'неуд')) {
                    return false;
                }
                return in_array($mark, ['зачет', 'зачтено', 'удовл', 'удовлетворительно', 'хорошо', 'отлично', '3', '4', '5'])
                    || ((int)($row->flagpassed ?? 0) === 1);
            })->count();

            $noShowCount = $allSavedStudents->filter(function ($row) {
                $mark = mb_strtolower(trim((string)($row->markitog ?? '')));
                return str_contains($mark, 'неяв');
            })->count();

            $noPassedCount = max(0, $appearedCount - $passedCount);

            $employeesList = collect($protocol->demand?->employees ?? []);
            $menCount   = $employeesList->where('gender_key', '1')->count();
            $womenCount = $employeesList->where('gender_key', '2')->count();

            if (\Illuminate\Support\Facades\Schema::hasTable('uc_ext_report')) {
                $reportCols = \Illuminate\Support\Facades\Schema::getColumnListing('uc_ext_report');
                $statsUpdate = [];

                if (in_array('show', $reportCols)) {
                    $statsUpdate['show']       = $appearedCount;
                }
                if (in_array('Show', $reportCols)) {
                    $statsUpdate['Show']       = $appearedCount;
                }
                if (in_array('passed', $reportCols)) {
                    $statsUpdate['passed']     = $passedCount;
                }
                if (in_array('noshow', $reportCols)) {
                    $statsUpdate['noshow']     = $noShowCount;
                }
                if (in_array('nopassed', $reportCols)) {
                    $statsUpdate['nopassed']   = $noPassedCount;
                }
                if (in_array('countman', $reportCols)) {
                    $statsUpdate['countman']   = $menCount;
                }
                if (in_array('countwoman', $reportCols)) {
                    $statsUpdate['countwoman'] = $womenCount;
                }

                if (!empty($statsUpdate)) {
                    DB::table('uc_ext_report')
                        ->where('id_protocol', $protocol->prot_id)
                        ->update($statsUpdate);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Ошибка пересчета итогов отчета для протокола #{$protocol->prot_id}: " . $e->getMessage());
        }

        // Председатель
        $chairmanFio = $request->input('chairman_fio');
        $dbChairman = DB::table('comission_members')->where('fio', $chairmanFio)->first();
        if (!empty($chairmanFio)) {
            \App\Models\UcExtCommissionprotocol::create([
                'id_compr'          => (string) Str::uuid(),
                'id_protocol'       => $protocol->prot_id,
                'id_listcommission' => $dbChairman ? $dbChairman->id : 1,
                'fio'               => $chairmanFio,
                'staff'             => $dbChairman ? $dbChairman->position : 'Председатель комиссии',
                'note'              => 'Председатель',
                'sortorder'         => 1,
            ]);
        }

        // Заместитель
        $deputyFio = $request->input('deputy_fio');
        if (!empty($deputyFio)) {
            $dbDeputy = DB::table('comission_members')->where('fio', $deputyFio)->first();
            \App\Models\UcExtCommissionprotocol::create([
                'id_compr'          => (string) Str::uuid(),
                'id_protocol'       => $protocol->prot_id,
                'id_listcommission' => $dbDeputy ? $dbDeputy->id : 2,
                'fio'               => $deputyFio,
                'staff'             => $dbDeputy ? $dbDeputy->position : 'Заместитель председателя',
                'note'              => 'Заместитель председателя',
                'sortorder'         => 2,
            ]);
        }

        // Члены комиссии
        $memberIds = $request->input('comission_members', []);
        foreach ($memberIds as $index => $mId) {
            $dbMember = DB::table('comission_members')->find($mId);
            if ($dbMember) {
                \App\Models\UcExtCommissionprotocol::create([
                    'id_compr'          => (string) Str::uuid(),
                    'id_protocol'       => $protocol->prot_id,
                    'id_listcommission' => $dbMember->id,
                    'fio'               => $dbMember->fio,
                    'staff'             => $dbMember->position,
                    'note'              => 'Член комиссии',
                    'sortorder'         => 3 + $index,
                ]);
            }
        }

        if ($protocol->parent_protocol_id) {
            $this->checkAndCompleteMainEisotProtocol((int) $protocol->parent_protocol_id);
        }


        return redirect()->route('protocols.index')
            ->with('success', "Отчет по протоколу № {$protocol->prot_num} успешно сохранен.");
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        //
    }

    public function show(string $id)
    {
        //
    }

    public function edit(string $id)
    {
        //
    }

    public function destroy(string $id)
    {
        //
    }

    public function searchOrders(Request $request)
    {
        $search = $request->query('q');

        if (empty($search)) {
            return response()->json([]);
        }

        $orders = DB::table('orders')
            ->where('order_number', 'LIKE', "%{$search}%")
            ->select('id', 'order_number', 'order_date')
            ->limit(5)
            ->get();

        return response()->json($orders);
    }

    public function getJson($id)
    {
        $protocol = AppProtocol::with([
            'demand.course',
            'demand.teacher',
            'demand.curator',
            'demand.profession',
            'demand.audience',
            'demand.provider',
            'demand.city',
            'editor'
        ])->find($id);

        if (!$protocol) {
            return response()->json(['error' => 'Протокол не найден'], 404);
        }

        return response()->json($protocol);
    }

    public function exportExcel(Request $request, \App\Services\ExcelReportService $excelService, $id = null)
    {
        $protocolId = $id ?? $request->input('protocol_id') ?? $request->query('protocol_id');

        if (!$protocolId) {
            return redirect()->back()->with('error', 'Не удалось определить идентификатор протокола для выгрузки Excel.');
        }

        $spreadsheet = $excelService->generateProtocolReport($protocolId);

        $protocol = \App\Models\AppProtocol::findOrFail($protocolId);
        $fileName = "protocol_report_{$protocol->prot_num}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            if (ob_get_contents()) {
                ob_end_clean();
            }

            $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
            'Pragma' => 'public',
        ]);
    }

    public function exportYukos(\App\Services\ExcelReportService $excelService, $id)
    {
        try {
            $spreadsheet = $excelService->generateYukosProtocol($id);
            $protocol = AppProtocol::findOrFail($id);
            $fileName = "protocol_{$protocol->prot_num}.xlsx";

            return response()->streamDownload(function () use ($spreadsheet) {
                if (ob_get_contents()) {
                    ob_end_clean();
                }
                $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
                $writer->save('php://output');
            }, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
                'Pragma' => 'public',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Ошибка экспорта ЮКОС: ' . $e->getMessage(), [
                'protocol_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->back()->with('error', 'Ошибка формирования протокола: ' . $e->getMessage());
        }
    }

    private function whereCyrillicLike($query, string $column, string $searchValue): void
    {
        $upper = 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lower = 'абвгдеёжзийклмнопрстуфхцчшщъыьэюяabcdefghijklmnopqrstuvwxyz';
        $needle = mb_strtolower(trim($searchValue), 'UTF-8');

        $query->whereRaw(
            "TRANSLATE(CAST({$column} AS TEXT), '{$upper}', '{$lower}') LIKE ?",
            ["%{$needle}%"]
        );
    }

    public function createChildEisotProtocol(Request $request, $id)
    {
        $mainProtocol = AppProtocol::with(['demand.employees' => function ($q) {
            $q->orderBy('created_at')->orderBy('id');
        }])->findOrFail($id);

        if (!$mainProtocol->is_main) {
            return redirect()->back()->with('error', 'Дочерний протокол можно создать только из Основного протокола ЕИСОТ.');
        }

        $validated = $request->validate([
            'eisot_date'     => 'required|date',
            'employee_ids'   => 'required|array|min:1',
            'employee_ids.*' => 'integer',
        ]);

        // Все сотрудники заявки в том же порядке, как они отображаются в списке (1, 2, 3...)
        $allEmployees = collect($mainProtocol->demand?->employees ?? [])->values();

        if ($allEmployees->isEmpty()) {
            return redirect()->back()->with('error', 'В заявке нет слушателей.');
        }

        // Карта: ID сотрудника => его порядковый номер в списке заявки (1-based)
        $orderMap = [];
        foreach ($allEmployees as $index => $emp) {
            $orderMap[(int) $emp->id] = $index + 1;
        }

        $selectedIds = array_map('intval', $validated['employee_ids']);
        $selectedEmployees = $allEmployees->whereIn('id', $selectedIds)->values();

        if ($selectedEmployees->isEmpty()) {
            return redirect()->back()->with('error', 'Не выбрано ни одного слушателя.');
        }

        $createdProtocols = DB::transaction(function () use ($mainProtocol, $validated, $selectedEmployees, $orderMap) {
            $created = [];

            foreach ($selectedEmployees as $employee) {
                $orderNumber = $orderMap[(int) $employee->id] ?? 1;
                $childProtNum = "{$mainProtocol->prot_num}/{$orderNumber}";

                // Защита от повторного создания протокола на того же слушателя
                $existingChild = AppProtocol::where('parent_protocol_id', $mainProtocol->prot_id)
                    ->where('prot_num', $childProtNum)
                    ->first();

                if ($existingChild) {
                    $created[] = $existingChild;
                    continue;
                }

                $child = AppProtocol::create([
                    'prot_num'           => $childProtNum,
                    'group_num'          => $childProtNum,
                    'prot_status'        => 1, // В работе
                    'prot_date'          => $validated['eisot_date'],
                    'date_start'         => $mainProtocol->date_start ?? $validated['eisot_date'],
                    'date_end'           => $validated['eisot_date'],
                    'order_num'          => $mainProtocol->order_num,
                    'order_date'         => $mainProtocol->order_date,
                    'id_user_create'     => auth()->id() ?? 1,
                    'date_edit'          => now(),
                    'id_user_edit'       => auth()->id() ?? 1,
                    'row_version'        => 1,
                    'is_eisot'           => true,
                    'is_main'            => false,
                    'parent_protocol_id' => $mainProtocol->prot_id,
                ]);

                $idStudents = $this->findOrCreateUcStudent($employee);
                $fioFact = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''))
                    ?: ($employee->fio ?? $employee->name ?? '—');

                DB::table('uc_ext_studentsprotocol')->insert([
                    'id_studentprotocol' => (string) Str::uuid(),
                    'id_protocol'        => $child->prot_id,
                    'id_students'        => $idStudents,
                    'markitog'           => 'удовлетворительно',
                    'status'             => 'удовлетворительно',
                    'begindatefact'      => $mainProtocol->date_start ?? $validated['eisot_date'],
                    'enddatefact'        => $validated['eisot_date'],
                    'counthourfact'      => (float) ($mainProtocol->hoursbyprogram ?? 8),
                    'flagpassed'         => 'сдал',
                    'fiofact'            => $fioFact,
                    'stafffact'          => $employee->position ?? '—',
                    'departfact'         => $employee->department ?? '—',
                    'namecompanyfact'    => $employee->company ?? '—',
                    'gradefact'          => $employee->rank ?? null,
                ]);

                $created[] = $child;
            }

            return $created;
        });

        $numbersList = collect($createdProtocols)->pluck('prot_num')->implode(', ');
        $formattedDate = \Carbon\Carbon::parse($validated['eisot_date'])->format('d.m.Y');

        // Если выбран 1 слушатель — сразу открываем его протокол; если несколько — возвращаемся в Основной протокол со списком созданных
        if (count($createdProtocols) === 1) {
            return redirect()
                ->route('protocols.report.create', $createdProtocols[0]->prot_id)
                ->with('success', "Сформирован протокол ЕИСОТ № {$numbersList} от {$formattedDate}. Укажите регистрационный номер ЕИСОТ.");
        }

        return redirect()
            ->route('protocols.report.create', $mainProtocol->prot_id)
            ->with('success', "Сформированы протоколы ЕИСОТ ({$numbersList}) от {$formattedDate}. Откройте каждый протокол для внесения рег. номера.");
    }

    private function findOrCreateUcStudent($employee): string
    {
        $cleanSnils = !empty($employee->pfr_certificate) ? preg_replace('/[^0-9]/', '', $employee->pfr_certificate) : null;
        $tabNum = $employee->tab_number ?? null;
        $fioFact = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''))
            ?: ($employee->fio ?? $employee->name ?? '');

        if ($cleanSnils) {
            $st = DB::table('uc_ext_students')
                ->whereNotNull('snils')
                ->whereRaw("regexp_replace(snils, '[^0-9]', '', 'g') = ?", [$cleanSnils])
                ->first();
            if ($st) return $st->id_student;
        }

        if ($tabNum) {
            $st = DB::table('uc_ext_students')->where('personnelnumber', (string) $tabNum)->first();
            if ($st) return $st->id_student;
        }

        if ($fioFact !== '') {
            $st = DB::table('uc_ext_students')->where('fullname', 'LIKE', "%{$fioFact}%")->first();
            if ($st) return $st->id_student;
        }

        $idStudents = (string) Str::uuid();
        DB::table('uc_ext_students')->insert([
            'id_student'      => $idStudents,
            'personnelnumber' => $tabNum,
            'fullname'        => $fioFact,
            'dateofbirth'     => $employee->birth_date ?? null,
            'snils'           => $employee->pfr_certificate ?? null,
            'gender'          => $employee->gender ?? null,
            'staff'           => $employee->position ?? 'Внешний слушатель',
            'department'      => $employee->department ?? '—',
            'namecompany'     => $employee->company ?? 'Сторонняя организация',
        ]);

        return $idStudents;
    }

    /**
     * Проверяет, сдали ли ЕИСОТ все слушатели Основного протокола в дочерних протоколах,
     * и если да — переводит Основной протокол в "Завершён" (4), а заявку в "Принята" (accepted).
     */
    private function checkAndCompleteMainEisotProtocol(int $mainProtocolId): void
    {
        $mainProtocol = AppProtocol::with('demand.employees')->find($mainProtocolId);
        if (!$mainProtocol || !$mainProtocol->is_main) {
            return;
        }

        $childProtocols = AppProtocol::where('parent_protocol_id', $mainProtocol->prot_id)->get();
        if ($childProtocols->isEmpty()) {
            return;
        }

        foreach ($childProtocols as $child) {
            if ((int) $child->prot_status !== 4) {
                return;
            }
            $hasPassedWithReg = DB::table('uc_ext_studentsprotocol')
                ->where('id_protocol', $child->prot_id)
                ->whereNotNull('regnumber')
                ->exists();

            if (!$hasPassedWithReg) {
                return;
            }
        }

        // Все слушатели сдали ЕИСОТ и получили рег. номера — закрываем Основной протокол и заявку!
        $mainProtocol->update([
            'prot_status'  => 4, // Завершён
            'date_edit'    => now(),
            'id_user_edit' => auth()->id() ?? 1,
        ]);

        if ($mainProtocol->demand) {
            $mainProtocol->demand->update([
                'status' => \App\Models\Request::STATUS_ACCEPTED,
            ]);
        }
    }

    public function exportMintrudTemplate($id)
    {
        $protocol = AppProtocol::with(['demand.employees' => function ($q) {
            $q->orderBy('created_at')->orderBy('id');
        }])->findOrFail($id);

        $employees = collect($protocol->effective_demand?->employees ?? []);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Слушатели ЕИСОТ');

        $headers = [
            'LastName', 'FirstName', 'MiddleName', 'Phone', 'Email', 'Snils',
            'IsForeignSnils', 'ForeignSnils', 'Citizenship', 'Position', 'EmployerTitle', 'EmployerInn',
        ];
        $sheet->fromArray($headers, null, 'A1');

        $rowNum = 2;
        foreach ($employees as $emp) {
            $snilsDigits = preg_replace('/[^0-9]/', '', (string) ($emp->pfr_certificate ?? $emp->snils ?? ''));
            $snilsFormatted = strlen($snilsDigits) === 11
                ? substr($snilsDigits, 0, 3) . '-' . substr($snilsDigits, 3, 3) . '-' . substr($snilsDigits, 6, 3) . ' ' . substr($snilsDigits, 9, 2)
                : ($emp->pfr_certificate ?? $emp->snils ?? '');

            $employerTitle = trim((string) ($emp->level_3_name ?? $emp->company ?? 'ООО "РН-Юганскнефтегаз"'));
            $employerInn = str_contains(mb_strtolower($employerTitle), 'юганскнефтегаз') ? '8604035473' : ($emp->employer_inn ?? '8604035473');


            $sheet->fromArray([
                $emp->last_name ?? '',
                $emp->first_name ?? '',
                $emp->middle_name ?? '',
                $emp->phone ?? '',
                $emp->email ?? '',
                $snilsFormatted,
                'Нет',
                '',
                'Россия',
                $emp->position ?? '',
                $employerTitle,
                $employerInn,
            ], null, "A{$rowNum}");

            $sheet->setCellValueExplicit("F{$rowNum}", (string) $snilsFormatted, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("L{$rowNum}", (string) $employerInn, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $rowNum++;
        }

        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            if (ob_get_contents()) ob_end_clean();
            \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
        }, "mintrud_eisot_{$protocol->prot_num}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importMintrudRegistry(Request $request)
    {
        $request->validate([
            'mintrud_file' => 'required|file|mimes:xlsx,xls,csv,txt',
            'protocol_id'  => 'nullable|integer',
        ]);

        $file = $request->file('mintrud_file');
        $ext = mb_strtolower($file->getClientOriginalExtension());
        $log = [];
        $log[] = "Файл: {$file->getClientOriginalName()} (размер: {$file->getSize()} байт)";

        if (in_array($ext, ['csv', 'txt'], true)) {
            $rawContent = file_get_contents($file->getPathname());
            if (!mb_check_encoding($rawContent, 'UTF-8')) {
                $rawContent = mb_convert_encoding($rawContent, 'UTF-8', 'Windows-1251');
                $log[] = "Кодировка CSV конвертирована из Windows-1251 в UTF-8";
            }
            $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent);
            $lines = preg_split('/\r\n|\r|\n/', trim($rawContent));
            $firstLine = $lines[0] ?? '';
            $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
            $log[] = "Разделитель CSV: «{$delimiter}», всего строк: " . count($lines);

            $rows = [];
            foreach ($lines as $line) {
                if (trim($line) === '') continue;
                $rows[] = str_getcsv($line, $delimiter);
            }
        } else {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getPathname());
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
            $log[] = "Excel прочитан, всего строк: " . count($rows);
        }

        if (count($rows) < 2) {
            return redirect()->back()
                ->with('error', 'Файл реестра Минтруда пуст или не содержит строк данных.')
                ->with('mintrud_log', $log);
        }

        $headerRow = array_map(fn($h) => mb_strtolower(trim((string) $h)), $rows[0]);
        $log[] = "Найденные колонки: " . implode(' | ', array_filter($headerRow));

        $findCol = function (array $variants) use ($headerRow): ?int {
            foreach ($headerRow as $idx => $title) {
                foreach ($variants as $v) {
                    if ($title === $v || str_contains($title, $v)) {
                        return $idx;
                    }
                }
            }
            return null;
        };

        $colRegNum    = $findCol(['номер в реестре', 'номера в реестре']);
        $colLastName  = $findCol(['фамилия']);
        $colFirstName = $findCol(['имя']);
        $colMidName   = $findCol(['отчество']);
        $colSnils     = $findCol(['снилс']);
        $colProtNum   = $findCol(['номер протокола']);
        $colExamDate  = $findCol(['дата проверки знаний']);
        $colResult    = $findCol(['результат']);
        $colAnnulled  = $findCol(['аннулировано']);

        if ($colRegNum === null || ($colSnils === null && $colLastName === null)) {
            $log[] = "ОШИБКА: Не найдены обязательные колонки «Номер в реестре» или «СНИЛС»/«Фамилия».";
            return redirect()->back()
                ->with('error', 'Не распознана структура файла. Проверьте заголовки колонок.')
                ->with('mintrud_log', $log);
        }

        $updatedCount = 0;
        $dateMismatchWarnings = [];
        $affectedMainProtocolIds = [];

        $baseChildQuery = AppProtocol::where('is_eisot', true)->whereNotNull('parent_protocol_id');
        if ($request->filled('protocol_id')) {
            $baseChildQuery->where('parent_protocol_id', (int) $request->input('protocol_id'));
        }
        $candidateChildProtocols = $baseChildQuery->get();
        $log[] = "Доступно дочерних протоколов ЕИСОТ: " . $candidateChildProtocols->count() .
            " (" . $candidateChildProtocols->pluck('prot_num')->implode(', ') . ")";

        DB::transaction(function () use (
            $rows, $colRegNum, $colLastName, $colFirstName, $colMidName,
            $colSnils, $colProtNum, $colExamDate, $colResult, $colAnnulled,
            $candidateChildProtocols, &$updatedCount, &$dateMismatchWarnings, &$affectedMainProtocolIds, &$log
        ) {
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $rowNum = $i + 1;
                $regNumRaw = trim((string) ($row[$colRegNum] ?? ''));
                if ($regNumRaw === '') {
                    $log[] = "Строка {$rowNum}: пропущена (пустой Номер в реестре)";
                    continue;
                }

                if ($colAnnulled !== null) {
                    $annulVal = mb_strtolower(trim((string) ($row[$colAnnulled] ?? '')));
                    if (in_array($annulVal, ['да', '1', 'true', 'yes'], true)) {
                        $log[] = "Строка {$rowNum}: пропущена (аннулировано)";
                        continue;
                    }
                }

                $snilsClean = $colSnils !== null ? preg_replace('/[^0-9]/', '', (string) ($row[$colSnils] ?? '')) : '';
                $fioFromExcel = trim(
                    ($colLastName !== null ? ($row[$colLastName] ?? '') : '') . ' ' .
                    ($colFirstName !== null ? ($row[$colFirstName] ?? '') : '') . ' ' .
                    ($colMidName !== null ? ($row[$colMidName] ?? '') : '')
                );

                $protRaw = $colProtNum !== null ? trim((string) ($row[$colProtNum] ?? '')) : '';
                $protParts = preg_split('/\s+от\s+/ui', $protRaw);
                $protNumClean = trim($protParts[0] ?? '');
                $fallbackDateFromProt = trim($protParts[1] ?? '');

                $resultRaw = $colResult !== null ? mb_strtolower(trim((string) ($row[$colResult] ?? ''))) : '';
                $isPassedResult = str_contains($resultRaw, 'успешн') || str_contains($resultRaw, 'удовлетв') || $resultRaw === 'сдал';

                $excelDateStr = null;
                $rawDateVal = ($colExamDate !== null && !empty($row[$colExamDate])) ? $row[$colExamDate] : $fallbackDateFromProt;
                if (!empty($rawDateVal)) {
                    try {
                        $excelDateStr = is_numeric($rawDateVal)
                            ? \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($rawDateVal)->format('Y-m-d')
                            : \Carbon\Carbon::parse(trim((string) $rawDateVal))->format('Y-m-d');
                    } catch (\Throwable $e) {
                        $excelDateStr = null;
                    }
                }

                // Поиск студента по СНИЛС или по нормализованному ФИО
                $studentIds = [];
                if ($snilsClean !== '') {
                    $studentIds = DB::table('uc_ext_students')
                        ->whereNotNull('snils')
                        ->whereRaw("regexp_replace(snils, '[^0-9]', '', 'g') = ?", [$snilsClean])
                        ->pluck('id_student')
                        ->toArray();
                }

                $targetFioNorm = mb_strtolower(preg_replace('/\s+/u', ' ', $fioFromExcel));
                if (empty($studentIds) && $targetFioNorm !== '') {
                    $studentIds = DB::table('uc_ext_students')
                        ->select('id_student', 'fullname')
                        ->whereNotNull('fullname')
                        ->get()
                        ->filter(function ($st) use ($targetFioNorm) {
                            $dbFioNorm = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $st->fullname)));
                            return $dbFioNorm !== '' && (str_contains($dbFioNorm, $targetFioNorm) || str_contains($targetFioNorm, $dbFioNorm));
                        })
                        ->pluck('id_student')
                        ->toArray();
                }

                // Поиск дочернего протокола
                $childIds = $candidateChildProtocols->pluck('prot_id')->toArray();
                if ($protNumClean !== '') {
                    $matchedByNum = $candidateChildProtocols->filter(
                        fn($p) => mb_strtolower(trim((string) $p->prot_num)) === mb_strtolower($protNumClean)
                    )->pluck('prot_id')->toArray();

                    if (!empty($matchedByNum)) {
                        $childIds = $matchedByNum;
                    }
                }

                // Ищем строку в uc_ext_studentsprotocol по id_students ИЛИ напрямую по fiofact внутри дочернего протокола
                $stProtCandidates = DB::table('uc_ext_studentsprotocol')
                    ->whereIn('id_protocol', $childIds)
                    ->orderByDesc('id_protocol')
                    ->get();

                $stProtRow = $stProtCandidates->first(function ($r) use ($studentIds, $targetFioNorm) {
                    if (!empty($studentIds) && in_array($r->id_students, $studentIds, true)) {
                        return true;
                    }
                    if ($targetFioNorm !== '') {
                        $rowFioNorm = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($r->fiofact ?? ''))));
                        return $rowFioNorm !== '' && (str_contains($rowFioNorm, $targetFioNorm) || str_contains($targetFioNorm, $rowFioNorm));
                    }
                    return false;
                });

                if (!$stProtRow) {
                    $log[] = "Строка {$rowNum} ({$fioFromExcel}): не найдена в дочернем протоколе ({$protNumClean})";
                    continue;
                }


                $childProtocol = AppProtocol::find($stProtRow->id_protocol);
                if (!$childProtocol) continue;

                $ucDateStr = $childProtocol->prot_date
                    ? \Carbon\Carbon::parse($childProtocol->prot_date)->format('Y-m-d')
                    : null;

                $datesMatch = true;
                if ($excelDateStr && $ucDateStr && $excelDateStr !== $ucDateStr) {
                    $datesMatch = false;
                    $warn = "Протокол № {$childProtocol->prot_num} ({$stProtRow->fiofact}): дата УЦ (" .
                        \Carbon\Carbon::parse($ucDateStr)->format('d.m.Y') . ") ≠ дате ЕИСОТ (" .
                        \Carbon\Carbon::parse($excelDateStr)->format('d.m.Y') . ")";
                    $dateMismatchWarnings[] = $warn;
                    $log[] = "Строка {$rowNum}: ВНИМАНИЕ — {$warn}";
                }

                $regNumberInt = is_numeric($regNumRaw) ? (int) $regNumRaw : null;
                $docNumberStr = !is_numeric($regNumRaw) ? $regNumRaw : null;

                DB::table('uc_ext_studentsprotocol')
                    ->where('id_studentprotocol', $stProtRow->id_studentprotocol)
                    ->update([
                        'regnumber'      => $regNumberInt,
                        'documentnumber' => $docNumberStr,
                        'markitog'       => $isPassedResult ? 'удовлетворительно' : 'неудовлетворительно',
                        'status'         => $isPassedResult ? 'удовлетворительно' : 'неудовлетворительно',
                        'flagpassed'     => $isPassedResult ? 'сдал' : 'не сдал',
                    ]);

                if ($isPassedResult && $datesMatch && ($regNumberInt || $docNumberStr)) {
                    $childProtocol->update([
                        'prot_status'  => 4,
                        'date_edit'    => now(),
                        'id_user_edit' => auth()->id() ?? 1,
                    ]);
                    $log[] = "Строка {$rowNum} ({$fioFromExcel}): УСПЕХ — записан ID {$regNumRaw}, протокол № {$childProtocol->prot_num} ЗАКРЫТ";
                } else {
                    $log[] = "Строка {$rowNum} ({$fioFromExcel}): записан ID {$regNumRaw}, но протокол № {$childProtocol->prot_num} НЕ закрыт";
                }

                if ($childProtocol->parent_protocol_id) {
                    $affectedMainProtocolIds[] = (int) $childProtocol->parent_protocol_id;
                }
                $updatedCount++;
            }
        });

        foreach (array_unique($affectedMainProtocolIds) as $mainId) {
            $this->checkAndCompleteMainEisotProtocol($mainId);
        }

        \Illuminate\Support\Facades\Log::info('Импорт реестра Минтруда', $log);

        $msg = "Загружено из реестра Минтруда записей: {$updatedCount}.";
        if (!empty($dateMismatchWarnings)) {
            return redirect()->back()
                ->with('error', $msg . ' Расхождение дат (не закрыты): ' . implode('; ', $dateMismatchWarnings))
                ->with('mintrud_log', $log);
        }

        return redirect()->back()
            ->with('success', $msg)
            ->with('mintrud_log', $log);
    }

        public function importTestResults(Request $request, $id)
    {
        $request->validate([
            'test_results_file' => 'required|file|mimes:xlsx,xls,csv,txt,docx',
        ]);

        $protocol = AppProtocol::with(['demand.employees', 'parentProtocol.demand.employees'])->findOrFail($id);
        $demand = $protocol->effective_demand;
        $employees = collect($demand?->employees ?? []);

        if ($employees->isEmpty()) {
            return redirect()->back()->with('error', 'В протоколе нет слушателей для сопоставления результатов.');
        }

        $file = $request->file('test_results_file');
        $ext = mb_strtolower($file->getClientOriginalExtension());
        $rows = [];
        $log = ["Файл результатов: {$file->getClientOriginalName()}"];

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getPathname());
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } elseif (in_array($ext, ['csv', 'txt'], true)) {
            $raw = file_get_contents($file->getPathname());
            if (!mb_check_encoding($raw, 'UTF-8')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1251');
            }
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
            $lines = preg_split('/\r\n|\r|\n/', trim($raw));
            $firstLine = $lines[0] ?? '';
            $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',')
                ? ';'
                : (substr_count($firstLine, "\t") > 0 ? "\t" : ',');

            foreach ($lines as $line) {
                if (trim($line) === '') continue;
                $parts = str_getcsv($line, $delimiter);
                if (count($parts) === 1 && preg_match('/^(.+?)\s+[-–—:]?\s*(\d+(?:[.,]\d+)?)\s*%?$/u', trim($line), $m)) {
                    $parts = [trim($m[1]), trim($m[2])];
                }
                $rows[] = $parts;
            }
        } elseif ($ext === 'docx') {
            $zip = new \ZipArchive();
            if ($zip->open($file->getPathname()) === true) {
                $xmlContent = $zip->getFromName('word/document.xml');
                $zip->close();

                if ($xmlContent) {
                    $dom = new \DOMDocument();
                    @$dom->loadXML($xmlContent);
                    $trNodes = $dom->getElementsByTagName('tr');

                    if ($trNodes->length > 0) {
                        foreach ($trNodes as $tr) {
                            $rowCells = [];
                            foreach ($tr->getElementsByTagName('tc') as $tc) {
                                $rowCells[] = trim(preg_replace('/\s+/u', ' ', $tc->textContent));
                            }
                            if (!empty(array_filter($rowCells))) {
                                $rows[] = $rowCells;
                            }
                        }
                    } else {
                        foreach ($dom->getElementsByTagName('p') as $p) {
                            $text = trim(preg_replace('/\s+/u', ' ', $p->textContent));
                            if (preg_match('/^(.+?)\s+[-–—:]?\s*(\d+(?:[.,]\d+)?)\s*%?$/u', $text, $m)) {
                                $rows[] = [trim($m[1]), trim($m[2])];
                            }
                        }
                    }
                }
            }
        }

        if (empty($rows)) {
            return redirect()->back()->with('error', 'Не удалось извлечь данные из файла результатов.');
        }

                $colStudent = 0;
        $colScore = 1;
        $startRow = 0;

        $headerLower = array_map(fn($c) => mb_strtolower(trim((string) $c)), $rows[0]);
        $foundStudentCol = null;
        $foundScoreCol = null;

        foreach ($headerLower as $idx => $title) {
            if ($foundStudentCol === null && (str_contains($title, 'слушател') || str_contains($title, 'фио') || str_contains($title, 'сотрудник') || str_contains($title, 'табел'))) {
                $foundStudentCol = $idx;
            }
            if ($foundScoreCol === null && (str_contains($title, 'итог') || str_contains($title, 'результат') || str_contains($title, 'процент') || str_contains($title, 'балл'))) {
                $foundScoreCol = $idx;
            }
        }

        if ($foundStudentCol !== null || $foundScoreCol !== null) {
            $colStudent = $foundStudentCol ?? 0;
            $colScore = $foundScoreCol ?? 1;
            $startRow = 1;
        }

        $isOtMatrix = ((int) ($demand?->matrix_num ?? 0) === 4) || $protocol->is_eisot;
        $updatedCount = 0;

        DB::transaction(function () use ($rows, $startRow, $colStudent, $colScore, $employees, $protocol, $isOtMatrix, &$updatedCount, &$log) {
            for ($i = $startRow; $i < count($rows); $i++) {
                $row = $rows[$i];
                $studentRaw = trim((string) ($row[$colStudent] ?? ''));
                $scoreRaw = trim((string) ($row[$colScore] ?? ''));

                if ($studentRaw === '' || $scoreRaw === '') continue;

                $scoreClean = str_replace([',', '%', ' '], ['.', '', ''], $scoreRaw);
                if (!is_numeric($scoreClean)) continue;
                $percent = round((float) $scoreClean, 2);

                $isPassed = $percent >= 70;
                $markValue = $isOtMatrix
                    ? ($isPassed ? 'удовлетворительно' : 'неудовлетворительно')
                    : ($isPassed ? 'зачет' : 'незачет');
                $flagPassed = $isPassed ? 'сдал' : 'не сдал';
                $resultTestFormatted = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.') . '%';

                $digitsOnly = preg_replace('/[^0-9]/', '', $studentRaw);
                $fioNorm = mb_strtolower(preg_replace('/\s+/u', ' ', trim(preg_replace('/[0-9()\-]/u', ' ', $studentRaw))));

                $matchedEmp = $employees->first(function ($emp) use ($digitsOnly, $fioNorm) {
                    $empTab = preg_replace('/[^0-9]/', '', (string) ($emp->tab_number ?? $emp->tab_num ?? ''));
                    if ($digitsOnly !== '' && $empTab !== '' && ltrim($digitsOnly, '0') === ltrim($empTab, '0')) {
                        return true;
                    }
                    if ($fioNorm !== '') {
                        $empFio = mb_strtolower(preg_replace('/\s+/u', ' ', trim(
                            ($emp->last_name ?? '') . ' ' . ($emp->first_name ?? '') . ' ' . ($emp->middle_name ?? '')
                        )));
                        if ($empFio === '') {
                            $empFio = mb_strtolower(trim((string) ($emp->fio ?? $emp->name ?? '')));
                        }
                        return $empFio !== '' && (str_contains($empFio, $fioNorm) || str_contains($fioNorm, $empFio));
                    }
                    return false;
                });

                if (!$matchedEmp) {
                    $log[] = "Строка " . ($i + 1) . " («{$studentRaw}»): слушатель не найден в протоколе";
                    continue;
                }

                $idStudents = $this->findOrCreateUcStudent($matchedEmp);
                $fioFact = trim(($matchedEmp->last_name ?? '') . ' ' . ($matchedEmp->first_name ?? '') . ' ' . ($matchedEmp->middle_name ?? ''))
                    ?: ($matchedEmp->fio ?? $matchedEmp->name ?? '—');

                $existing = DB::table('uc_ext_studentsprotocol')
                    ->where('id_protocol', $protocol->prot_id)
                    ->where('id_students', $idStudents)
                    ->first();

                if ($existing) {
                    DB::table('uc_ext_studentsprotocol')
                        ->where('id_studentprotocol', $existing->id_studentprotocol)
                        ->update([
                            'resulttest' => $resultTestFormatted,
                            'markitog'   => $markValue,
                            'status'     => $markValue,
                            'flagpassed' => $flagPassed,
                        ]);
                } else {
                    DB::table('uc_ext_studentsprotocol')->insert([
                        'id_studentprotocol' => (string) Str::uuid(),
                        'id_protocol'        => $protocol->prot_id,
                        'id_students'        => $idStudents,
                        'resulttest'         => $resultTestFormatted,
                        'markitog'           => $markValue,
                        'status'             => $markValue,
                        'begindatefact'      => $protocol->date_start,
                        'enddatefact'        => $protocol->prot_date ?? $protocol->date_end,
                        'counthourfact'      => (float) ($protocol->program_hours ?? 8),
                        'flagpassed'         => $flagPassed,
                        'fiofact'            => $fioFact,
                        'stafffact'          => $matchedEmp->position ?? '—',
                        'departfact'         => $matchedEmp->level_4_name ?? $matchedEmp->department ?? '—',
                        'namecompanyfact'    => $matchedEmp->level_3_name ?? $matchedEmp->company ?? '—',
                        'gradefact'          => $matchedEmp->rank ?? null,
                    ]);
                }

                $log[] = "{$fioFact}: итог {$resultTestFormatted} → {$markValue} (" . ($isPassed ? 'Сдал: Да' : 'Сдал: Нет') . ")";
                $updatedCount++;
            }
        });

        return redirect()
            ->route('protocols.report.create', $protocol->prot_id)
            ->with('success', "Результаты тестирования загружены для {$updatedCount} слушателей (порог сдачи: ≥ 70%).")
            ->with('mintrud_log', $log);
    }
}
