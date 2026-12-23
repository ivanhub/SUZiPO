<?php

namespace App\Http\Controllers;

use App\Models\Request as TrainingRequestModel;
use App\Models\RequestEmployee;
use App\Models\AllUserSap;
use App\Models\CourseException;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use App\Models\EisotEmployeeNorm;


class RequestEmployeeController extends Controller
{
    /**
     * Показать сотрудников заявки
     */
    public function index(Request $request, int $requestId): View
    {
        $this->checkAccess($requestId);
        $trainingRequest = TrainingRequestModel::with('course')->findOrFail($requestId);

        $employees = RequestEmployee::where('request_id', $requestId)
            ->with('userSap')
            ->orderBy('created_at')
            ->get();

        // Проверяем каждого сотрудника
        foreach ($employees as $employee) {
            $this->applyChecks($employee, $trainingRequest);
        }

        return view('request_employees.index', compact('trainingRequest', 'employees'));
    }

    /**
     * Добавить сотрудника
     */
    public function store(Request $request, int $requestId): RedirectResponse
    {
        $this->checkAccess($requestId);
        $request->validate([
            'tab_number' => 'nullable|string|max:50',
            'full_name' => 'nullable|string|max:500',
            'position' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:255',
            'birth_date' => 'nullable|date',
            'pfr_certificate' => 'nullable|string|max:50',
            'citizenship' => 'nullable|string|max:100',
        ]);

        $trainingRequest = TrainingRequestModel::with('course')->findOrFail($requestId);

        $data = [
            'request_id' => $requestId,
            'status' => 'active',
        ];

                if ($request->filled('tab_number')) {
            $tabInput = trim($request->tab_number);
            $userSap = AllUserSap::where('tab_number', $tabInput)
                ->orWhere('tab_number', ltrim($tabInput, '0'))
                ->first();

            if (!$userSap) {
                $normInfo = EisotEmployeeNorm::findEmployeeInfoByTab($tabInput);
                $data['tab_number'] = $tabInput;
                $data['status'] = 'dismissed';
                $data['warning_type'] = 'dismissed';
                $data['warning_message'] = 'Сотрудник не найден в SAP. Возможно уволен.';

                if ($normInfo && $normInfo->fio) {
                    $parts = preg_split('/\s+/', trim($normInfo->fio));
                    $data['last_name'] = $parts[0] ?? null;
                    $data['first_name'] = $parts[1] ?? null;
                    $data['middle_name'] = $parts[2] ?? null;
                    $data['position'] = $normInfo->position;
                    $data['department'] = $normInfo->work_location;
                }
            } else {
                $data['user_sap_id'] = $userSap->id;
                $this->copySapData($data, $userSap);

                $duplicateCheck = $this->checkDuplicate($userSap, $trainingRequest);
                if ($duplicateCheck['duplicate']) {
                    return redirect()->back()->with('error', $duplicateCheck['message']);
                }
                $data['status'] = 'active';
            }
        }

        $fullNameForCheck = trim(($data['last_name'] ?? '') . ' ' . ($data['first_name'] ?? '') . ' ' . ($data['middle_name'] ?? ''));
        $targetInfo = $this->resolveTargetRequestForEmployee(
            $trainingRequest,
            $data['tab_number'] ?? $request->tab_number,
            $fullNameForCheck ?: null
        );

        $targetRequest = $targetInfo['request'];
        $data['request_id'] = $targetRequest->id;
        $data['is_eisot'] = $targetInfo['requires_eisot'];

        // Если перенесли в другую заявку — перепроверяем дубликат именно в целевой заявке
        if ($targetRequest->id !== $trainingRequest->id && !empty($data['user_sap_id'])) {
            $alreadyInTarget = RequestEmployee::where('request_id', $targetRequest->id)
                ->where('user_sap_id', $data['user_sap_id'])
                ->exists();
            if ($alreadyInTarget) {
                return redirect()->back()->with('error', "Сотрудник уже добавлен в парную ЕИСОТ-заявку № {$targetRequest->req_id}.");
            }
        }

        RequestEmployee::create($data);

        if ($targetInfo['split_created']) {
            $typeLabel = $targetInfo['requires_eisot'] ? 'с ЕИСОТ' : 'без ЕИСОТ';
            return redirect()
                ->route('request-employees.index', $requestId)
                ->with('eisot_split_notice', [
                    'message'    => "Сотрудник требует обучение {$typeLabel} и был автоматически перенесён в отдельную заявку № {$targetRequest->req_id}.",
                    'target_id'  => $targetRequest->id,
                    'target_num' => $targetRequest->req_id,
                    'is_eisot'   => $targetInfo['requires_eisot'],
                ]);
        }

        return redirect()
            ->route('request-employees.index', $requestId)
            ->with('success', 'Сотрудник добавлен в заявку.');
    }

    /**
     * Пакетное добавление сотрудников
     */
    public function storeBulk(Request $request, int $requestId): RedirectResponse
    {
        $this->checkAccess($requestId);
        $request->validate([
            'tab_numbers' => 'required|string',
        ]);

        $trainingRequest = TrainingRequestModel::with('course')->findOrFail($requestId);

        $tabNumbers = array_filter(array_map('trim', explode("\n", $request->tab_numbers)));
        $tabNumbers = array_filter($tabNumbers, fn($v) => $v !== '');

        if (empty($tabNumbers)) {
            return redirect()
                ->back()
                ->with('error', 'Введите хотя бы один табельный номер.');
        }

        $usersSap = AllUserSap::whereIn('tab_number', $tabNumbers)->get()->keyBy('tab_number');

        $addedCount = 0;
        $notFound = [];
        $errors = [];
        $splitStats = [];

        foreach ($tabNumbers as $tabNumber) {
            $userSap = $usersSap->get($tabNumber);

            if (!$userSap) {
                // Пункт 8: Добавляем как уволенного
                RequestEmployee::create([
                    'request_id' => $requestId,
                    'tab_number' => $tabNumber,
                    'status' => 'dismissed',
                    'warning_type' => 'dismissed',
                    'warning_message' => 'Сотрудник не найден в SAP. Возможно уволен.',
                    //                    'last_name' => 'Не найден в SAP',
                    //                    'first_name' => 'Таб. №' . $tabNumber,
                ]);
                $notFound[] = $tabNumber;
                $addedCount++;
                continue;
            }

            // Пункт 7: Проверка на дубликат
            $existsInCurrent = RequestEmployee::where('request_id', $requestId)
                ->where('user_sap_id', $userSap->id)
                ->exists();

            if ($existsInCurrent) {
                $errors[] = "Сотрудник {$userSap->full_name} (таб. №{$tabNumber}) уже добавлен.";
                continue;
            }

            $duplicateCheck = $this->checkDuplicate($userSap, $trainingRequest);
            $data = [
                'request_id' => $requestId,
                'user_sap_id' => $userSap->id,
                'tab_number' => $tabNumber,
            ];
            // Сохраняем ВСЕ данные из SAP
            $this->copySapData($data, $userSap);

            $duplicateCheck = $this->checkDuplicate($userSap, $trainingRequest);

            if ($duplicateCheck['duplicate']) {
                $data['status'] = 'blocked';
                $data['warning_type'] = 'duplicate';
                $data['warning_message'] = $duplicateCheck['message'];
            } else {
                $data['status'] = 'active';
            }

            $targetInfo = $this->resolveTargetRequestForEmployee($trainingRequest, $tabNumber, $userSap->full_name);
            $targetRequest = $targetInfo['request'];

            $existsInTarget = RequestEmployee::where('request_id', $targetRequest->id)
                ->where('user_sap_id', $userSap->id)
                ->exists();

            if ($existsInTarget) {
                $errors[] = "Сотрудник {$userSap->full_name} (таб. №{$tabNumber}) уже добавлен в заявку № {$targetRequest->req_id}.";
                continue;
            }

            $data = [
                'request_id'  => $targetRequest->id,
                'user_sap_id' => $userSap->id,
                'tab_number'  => $tabNumber,
                'is_eisot'    => $targetInfo['requires_eisot'],
            ];
            $this->copySapData($data, $userSap);

            $duplicateCheck = $this->checkDuplicate($userSap, $targetRequest);
            if ($duplicateCheck['duplicate']) {
                $data['status'] = 'blocked';
                $data['warning_type'] = 'duplicate';
                $data['warning_message'] = $duplicateCheck['message'];
            } else {
                $data['status'] = 'active';
            }

            RequestEmployee::create($data);

            if ($targetInfo['split_created']) {
                $splitStats[$targetRequest->id] = [
                    'target_id'  => $targetRequest->id,
                    'target_num' => $targetRequest->req_id,
                    'is_eisot'   => $targetInfo['requires_eisot'],
                    'count'      => ($splitStats[$targetRequest->id]['count'] ?? 0) + 1,
                ];
            } else {
                $addedCount++;
            }
        }

        $message = "Добавлено: {$addedCount}.";

        if (!empty($notFound)) {
            $message .= " Не найдены: " . implode(', ', array_slice($notFound, 0, 5));
        }

        if (!empty($errors)) {
            $message .= " Ошибки: " . implode('; ', array_slice($errors, 0, 3));
        }

        $redirect = redirect()->route('request-employees.index', $requestId);

        if (!empty($splitStats)) {
            $firstSplit = reset($splitStats);
            $typeLabel = $firstSplit['is_eisot'] ? 'с ЕИСОТ' : 'без ЕИСОТ';
            $redirect->with('eisot_split_notice', [
                'message'    => "Часть сотрудников ({$firstSplit['count']} чел.) требует обучение {$typeLabel} и была автоматически распределена в отдельную заявку № {$firstSplit['target_num']}.",
                'target_id'  => $firstSplit['target_id'],
                'target_num' => $firstSplit['target_num'],
                'is_eisot'   => $firstSplit['is_eisot'],
            ]);
        }

        if ($addedCount > 0 || empty($splitStats)) {
            $redirect->with($addedCount > 0 ? 'success' : 'error', $message);
        }

        return $redirect;

        // return redirect()
        //     ->route('request-employees.index', $requestId)
        //     ->with($addedCount > 0 ? 'success' : 'error', $message);
    }

    /**
     * Копирование данных из SAP в request_employees
     */
    private function copySapData(array &$data, AllUserSap $userSap): void
    {
        $data['tab_number'] = $userSap->tab_number;
        $data['last_name'] = $userSap->last_name;
        $data['first_name'] = $userSap->first_name;
        $data['middle_name'] = $userSap->middle_name;
        $data['birth_date'] = $userSap->birth_date;
        $data['gender'] = $userSap->gender;
        $data['gender_key'] = $userSap->gender_key;
        $data['pfr_certificate'] = $userSap->pfr_certificate;
        $data['position'] = $userSap->position;
        $data['rank'] = $userSap->rank;
        $data['level_4_name'] = $userSap->level_4_name;
        $data['level_3_name'] = $userSap->level_3_name;
        $data['duv_b'] = $userSap->duv_b;
        $data['mvz'] = $userSap->mvz;
        $data['employee_category'] = $userSap->employee_category;
    }



    /**
     * Проверка дубликата (пункт 7)
     */

    private function checkDuplicate(AllUserSap $userSap, TrainingRequestModel $currentRequest): array
    {
        // Получаем название курса текущей заявки
        $currentCourse = $currentRequest->course;

        // Проверяем, если курс в исключениях - пропускаем проверку
        if ($currentCourse) {
            $isException = CourseException::where('course_name', $currentCourse->course)->exists();
            if ($isException) {
                return ['duplicate' => false];
            }
        }

        $courseId = $currentRequest->course_id;

        // Ищем ТОЛЬКО ПРОШЛЫЕ заявки (не текущую)
        $pastRequests = TrainingRequestModel::where('course_id', $courseId)
            ->where('id', '!=', $currentRequest->id)
            ->pluck('id');

        if ($pastRequests->isEmpty()) {
            return ['duplicate' => false];
        }

        // Ищем сотрудника в прошлых заявках
        $pastEmployee = RequestEmployee::whereIn('request_id', $pastRequests)
            ->where('user_sap_id', $userSap->id)
            ->with('userSap')
            ->first();

        if (!$pastEmployee) {
            return ['duplicate' => false];
        }

        // Проверяем должность
        if ($pastEmployee->userSap && $pastEmployee->userSap->position === $userSap->position) {
            return [
                'duplicate' => true,
                'message' => "{$userSap->full_name} уже проходил обучение. (Должность совпадает)."
            ];
        }

        return ['duplicate' => false];
    }
    /**
     * Проверка просроченности документа (пункт 9)
     */
    private function checkExpired(RequestEmployee $employee): array
    {
        if (!$employee->document_issue_date || !$employee->reissue_period) {
            return ['expired' => false];
        }

        $expiryDate = $employee->calculateExpiryDate();

        if ($expiryDate && $expiryDate->lt(now())) {
            return [
                'expired' => true,
                'message' => "Документ просрочен {$expiryDate->diffForHumans()}"
            ];
        }

        return ['expired' => false];
    }

    /**
     * Применить все проверки к сотруднику
     */
    private function applyChecks(RequestEmployee $employee, TrainingRequestModel $trainingRequest): void
    {
        $updates = [];

        // Получаем название курса для проверки исключений
        $currentCourse = $trainingRequest->course;
        $isException = false;
        if ($currentCourse) {
            $isException = CourseException::where('course_name', $currentCourse->course)->exists();
        }

        // СБРАСЫВАЕМ статусы, которые больше не актуальны
        // Если курс в исключениях или курс изменился - сбрасываем duplicate
        if ($employee->status == 'blocked' && $employee->warning_type == 'duplicate') {
            if ($isException) {
                $updates['status'] = 'active';
                $updates['warning_type'] = null;
                $updates['warning_message'] = null;
            } else {
                // Пересчитываем дубликат заново
                $duplicateCheck = $this->checkDuplicate($employee->userSap, $trainingRequest);
                if (!$duplicateCheck['duplicate']) {
                    $updates['status'] = 'active';
                    $updates['warning_type'] = null;
                    $updates['warning_message'] = null;
                }
            }
        }

        // Пункт 8: Проверка на увольнение
        if ($employee->user_sap_id && !$employee->userSap) {
            $updates['status'] = 'dismissed';
            $updates['warning_type'] = 'dismissed';
            $updates['warning_message'] = 'Сотрудник уволен (не найден в SAP)';
        }

        // Пункт 8: Проверка на отсутствие в период обучения
        if ($employee->userSap && $trainingRequest->start_date && $trainingRequest->end_date) {
            $hasAbsence = RequestEmployee::where('user_sap_id', $employee->user_sap_id)
                ->where('request_id', '!=', $trainingRequest->id)
                ->where('absence_start_date', '<=', $trainingRequest->end_date)
                ->where('absence_end_date', '>=', $trainingRequest->start_date)
                ->exists();

            if ($hasAbsence) {
                $updates['status'] = 'warning';
                $updates['warning_type'] = 'absence';
                $updates['warning_message'] = 'Сотрудник отсутствует в период обучения';
            }
        }

        // Пункт 9: Проверка на просроченность
        if ($employee->document_issue_date && $employee->reissue_period) {
            $expiredCheck = $this->checkExpired($employee);
            if ($expiredCheck['expired']) {
                $updates['status'] = 'expired';
                $updates['warning_type'] = 'expired';
                $updates['warning_message'] = 'Документ об обучении просрочен';
            }
        }

        // Пункт 7: Проверка на дубликат - если курс не в исключениях
        if ($employee->userSap && !$isException) {
            // Проверяем, является ли текущая заявка первой для этого сотрудника
            $firstEmployee = RequestEmployee::where('user_sap_id', $employee->user_sap_id)
                ->whereHas('request', function ($q) use ($trainingRequest) {
                    $q->where('course_id', $trainingRequest->course_id);
                })
                ->orderBy('created_at')
                ->first();

            // Если этот сотрудник добавлен в текущей заявке первым - не блокируем
            if ($firstEmployee && $firstEmployee->request_id == $trainingRequest->id) {
                // Это первая заявка - не блокируем
                if ($employee->status == 'blocked' && $employee->warning_type == 'duplicate') {
                    $updates['status'] = 'active';
                    $updates['warning_type'] = null;
                    $updates['warning_message'] = null;
                }
            } else {
                // Проверяем дубликат
                $duplicateCheck = $this->checkDuplicate($employee->userSap, $trainingRequest);
                if ($duplicateCheck['duplicate']) {
                    $updates['status'] = 'blocked';
                    $updates['warning_type'] = 'duplicate';
                    $updates['warning_message'] = $duplicateCheck['message'];
                } else {
                    // Если раньше был блокирован как дубликат - сбрасываем
                    if ($employee->status == 'blocked' && $employee->warning_type == 'duplicate') {
                        $updates['status'] = 'active';
                        $updates['warning_type'] = null;
                        $updates['warning_message'] = null;
                    }
                }
            }
        }

        if (!empty($updates)) {
            $employee->update($updates);
        }
    }
    /**
     * Удалить сотрудника из заявки
     */
    public function destroy(int $requestId, int $employeeId): RedirectResponse
    {
        $this->checkAccess($requestId);
        $employee = RequestEmployee::where('request_id', $requestId)
            ->where('id', $employeeId)
            ->firstOrFail();

        $employee->delete();

        return redirect()
            ->route('request-employees.index', $requestId)
            ->with('success', 'Сотрудник удален из заявки.');
    }

    /**
     * Обновить дополнительные поля сотрудника
     */
    public function update(Request $request, int $requestId, int $employeeId): RedirectResponse
    {
        $employee = RequestEmployee::where('request_id', $requestId)
            ->where('id', $employeeId)
            ->firstOrFail();

        $validated = $request->validate([
            'absence_start_date' => 'nullable|date',
            'absence_end_date' => 'nullable|date',
            'absence_reason' => 'nullable|string|max:1000', // Добавить
            'absence_type' => 'nullable|string|max:50',
            'distance_learning_date' => 'nullable|date',
            'fulltime_learning_date' => 'nullable|date',
            'note' => 'nullable|string|max:1000',
            'document_issue_date' => 'nullable|date',
            'reissue_period' => 'nullable|string|max:50',
        ]);

        // Проверяем, заполнена ли причина отсутствия
        $absenceReasonFilled = !empty($validated['absence_reason']);
        $employee->update($validated);

        // Если причина отсутствия заполнена - отправляем уведомление куратору
        if ($absenceReasonFilled) {
            $this->notifyCurator($employee, $requestId);
        }

        // Применяем проверки после обновления
        $trainingRequest = TrainingRequestModel::with('course')->findOrFail($requestId);
        $this->applyChecks($employee, $trainingRequest);

        return redirect()
            ->route('request-employees.index', $requestId)
            ->with('success', 'Данные сотрудника обновлены.');
    }

    /**
     * Отправка уведомления куратору
     */
    private function notifyCurator(RequestEmployee $employee, int $requestId): void
    {
        $trainingRequest = TrainingRequestModel::with('curator')->find($requestId);

        //проверка поля email при отправке
        //    dd([        'has_request' => (bool)$trainingRequest, 'has_curator' => $trainingRequest ? (bool)$trainingRequest->curator : false,        'curator_email' => $trainingRequest?->curator?->email ?? 'EMAIL ОТСУТСТВУЕТ'    ]);

        if (!$trainingRequest || !$trainingRequest->curator || !$trainingRequest->curator->email) {
            return;
        }

        $curator = $trainingRequest->curator;

        // Безопасно получаем имя сотрудника
        $employeeName = $employee->full_name ?: 'Сотрудник';
        $tabNumber = $employee->tab_number ?: '—';
        $absenceReason = $employee->absence_reason ?: '—';

        // Форматируем даты ЗАРАНЕЕ, а не внутри строки
        $startDate = $employee->absence_start_date instanceof \Carbon\Carbon
            ? $employee->absence_start_date->format('d.m.Y')
            : ($employee->absence_start_date ?: '—');

        $endDate = $employee->absence_end_date instanceof \Carbon\Carbon
            ? $employee->absence_end_date->format('d.m.Y')
            : ($employee->absence_end_date ?: '—');

        $subject = "Уведомление об отсутствии сотрудника в заявке #{$requestId}";

        $message = "
        <h2>Уведомление об отсутствии сотрудника</h2>
        <p><strong>Заявка:</strong> #{$requestId}</p>
        <p><strong>Сотрудник:</strong> {$employeeName}</p>
        <p><strong>Табельный номер:</strong> {$tabNumber}</p>
        <p><strong>Дата начала отсутствия:</strong> {$startDate}</p>
        <p><strong>Дата окончания отсутствия:</strong> {$endDate}</p>
        <p><strong>Причина отсутствия:</strong> {$absenceReason}</p>
    ";

        // Отправляем email куратору
        \Illuminate\Support\Facades\Mail::html($message, function ($mail) use ($curator, $subject) {
            $mail->to($curator->email)
                ->subject($subject);
        });
    }

    /**
     * Проверка доступа к сотрудникам заявки
     */
    private function checkAccess(int $requestId): void
    {
        $user = auth()->user();

        if (!$user) {
            abort(403, 'Пожалуйста, авторизуйтесь');
        }

        $request = \App\Models\Request::findOrFail($requestId);

        // Админ имеет полный доступ
        if ($user->hasRole('admin')) {
            return;
        }

        // Если заявка в статусе "Создана" - только urp, urp admin, admin могут управлять сотрудниками
        if ($request->status === 'Создана' || $request->status === 'created') {
            if (!$user->hasAnyRole(['urp', 'urp admin', 'ooo'])) {
                abort(403, 'У вас нет прав на добавление сотрудников в заявку в статусе "Создана"');
            }
        }

        // Если заявка отправлена - ooo, ooo admin, ooo chief могут управлять сотрудниками
        if ($request->status === 'Отправлена' || $request->status === 'sent' || $request->status === 'in_progress') {
            if (!$user->hasAnyRole(['ooo', 'ooo admin', 'ooo chief'])) {
                abort(403, 'У вас нет прав на редактирование сотрудников отправленной заявки');
            }
        }
    }

    /**
     * Определяет целевую заявку для сотрудника с учётом правила разделения ЕИСОТ / не ЕИСОТ:
     * - Если в заявке только один тип сотрудников — заявка остаётся одна с соответствующим флагом is_eisot.
     * - При смешанном составе исходная заявка (например, 4-ЮЛ) ВСЕГДА становится ЕИСОТ (is_eisot = true),
     *   а для сотрудников без ЕИСОТ создаётся новая заявка со следующим инкрементом (5-ЮЛ, is_eisot = false).
     */
    private function resolveTargetRequestForEmployee(
        TrainingRequestModel $currentRequest,
        ?string $tabNumber,
        ?string $fullName
    ): array {
        $courseName = $currentRequest->course?->course;
        $requiresEisot = EisotEmployeeNorm::checkEmployeeRequiresEisot($tabNumber, $fullName, $courseName);

        // Определяем корневую (исходную) и парную заявки
        $rootRequest = $currentRequest->parent_request_id
            ? (TrainingRequestModel::find($currentRequest->parent_request_id) ?? $currentRequest)
            : $currentRequest;

        $rootEmployeesCount = RequestEmployee::where('request_id', $rootRequest->id)->count();
        $pairedRequest = TrainingRequestModel::where('parent_request_id', $rootRequest->id)->first();

        // 1. В корневой заявке ещё нет сотрудников и нет парной заявки —
        //    подстраиваем флаг самой заявки под первого добавленного сотрудника
        if ($rootEmployeesCount === 0 && !$pairedRequest) {
            if ((bool) $rootRequest->is_eisot !== $requiresEisot) {
                $rootRequest->update(['is_eisot' => $requiresEisot]);
            }
            return [
                'request'        => $rootRequest,
                'requires_eisot' => $requiresEisot,
                'split_created'  => false,
            ];
        }

        // 2. Если тип нового сотрудника совпадает с типом корневой заявки — кладём в неё
        if ((bool) $rootRequest->is_eisot === $requiresEisot) {
            return [
                'request'        => $rootRequest,
                'requires_eisot' => $requiresEisot,
                'split_created'  => false,
            ];
        }

        // 3. СМЕШАННЫЙ СОСТАВ:
        //    Если корневая заявка (4-ЮЛ) была обычной, а пришёл сотрудник с ЕИСОТ —
        //    переводим 4-ЮЛ в ЕИСОТ, создаём 5-ЮЛ (без ЕИСОТ) и переносим туда старых обычных сотрудников!
        if (!$rootRequest->is_eisot && $requiresEisot) {
            $regularRequest = $pairedRequest;

            if (!$regularRequest) {
                $regularRequest = $this->createPairedRequest($rootRequest, false);
            }

            // Переносим всех ранее добавленных обычных сотрудников из 4-ЮЛ в 5-ЮЛ
            RequestEmployee::where('request_id', $rootRequest->id)
                ->update(['request_id' => $regularRequest->id]);

            // Саму 4-ЮЛ делаем заявкой ЕИСОТ
            $rootRequest->update(['is_eisot' => true]);

            return [
                'request'        => $rootRequest,
                'requires_eisot' => true,
                'split_created'  => true,
                'notice_request' => $regularRequest, // для уведомления о созданной 5-ЮЛ
            ];
        }

        // 4. Корневая заявка (4-ЮЛ) уже ЕИСОТ, а пришёл сотрудник БЕЗ ЕИСОТ —
        //    направляем его в парную обычную заявку (5-ЮЛ)
        $regularRequest = $pairedRequest ?: $this->createPairedRequest($rootRequest, false);

        return [
            'request'        => $regularRequest,
            'requires_eisot' => false,
            'split_created'  => true,
            'notice_request' => $regularRequest,
        ];
    }

    /**
     * Создаёт парную заявку-копию со следующим по инкременту номером
     */
    private function createPairedRequest(TrainingRequestModel $sourceRequest, bool $isEisot): TrainingRequestModel
    {
        $prefix = 'ЮНГ';
        if ($sourceRequest->req_id && str_contains($sourceRequest->req_id, '-')) {
            $parts = explode('-', $sourceRequest->req_id);
            $prefix = end($parts) ?: 'ЮНГ';
        }

        if ($prefix === 'ЮНГ') {
            $maxNum = TrainingRequestModel::where('req_id', 'LIKE', '%-ЮНГ')->max('req_number');
        } else {
            $maxNum = TrainingRequestModel::where(function ($q) {
                $q->where('req_id', 'LIKE', '%-ЮЛ')->orWhere('req_id', 'LIKE', '%-ФЛ');
            })->max('req_number');
        }

        $nextGlobalNumber = $maxNum ? (int) $maxNum + 1 : 1;
                $maxPrefixNumber = (int) \Illuminate\Support\Facades\DB::table('requests')
            ->where('req_id', 'LIKE', "%-{$prefix}")
            ->selectRaw("MAX(CAST(NULLIF(split_part(req_id, '-', 1), '') AS INTEGER)) as max_num")
            ->value('max_num');

        $nextPrefixNumber = $maxPrefixNumber + 1;
        $nextReqId = "{$nextPrefixNumber}-{$prefix}";

        while (\Illuminate\Support\Facades\DB::table('requests')->where('req_id', $nextReqId)->exists()) {
            $nextPrefixNumber++;
            $nextReqId = "{$nextPrefixNumber}-{$prefix}";
        }

        $cloneData = $sourceRequest->only([
            'one_time', 'start_date', 'end_date', 'issue_date', 'education_form',
            'employee_type', 'production_break', 'provider_id', 'course_id', 'matrix_num',
            'country', 'city_id', 'profession_id', 'learn_reason_id', 'learning_resource_id',
            'learning_type_id', 'event_type_id', 'discipline_id', 'cost_profit',
            'audience_id', 'teacher_id', 'curator_id',
        ]);


        $cloneData['user_id'] = auth()->id() ?? $sourceRequest->user_id;
        $cloneData['status'] = 'Создана';
        $cloneData['req_number'] = $nextGlobalNumber;
        $cloneData['req_id'] = $nextReqId;
        $cloneData['is_eisot'] = $isEisot;
        $cloneData['parent_request_id'] = $sourceRequest->id;

        return TrainingRequestModel::create($cloneData);
    }
}
