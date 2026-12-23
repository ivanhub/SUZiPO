<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\ProtocolController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\TrainingTypeController;
use App\Http\Controllers\ProfessionController;
use App\Http\Controllers\QualificationController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\RequestsCourseController;
use App\Http\Controllers\RequestsCityController;
use App\Http\Controllers\RequestsProviderController;
use App\Http\Controllers\RequestsProfessionController;
use App\Http\Controllers\RequestsLearningTypeController;
use App\Http\Controllers\RequestsLearningResourceController;
use App\Http\Controllers\RequestsEventsTypeController;
use App\Http\Controllers\RequestsLearnReasonController;
use App\Http\Controllers\RequestsTeachersController;
use App\Http\Controllers\RequestsCuratorController;
use App\Http\Controllers\RequestsAudienceController;
use App\Http\Controllers\RequestsDisciplineController;
use App\Http\Controllers\AllUserSapController;
use App\Http\Controllers\RequestEmployeeController;
use App\Http\Controllers\MatrixController;
use App\Http\Controllers\MatrixCourseController;
use App\Http\Controllers\MatrixDpoController;
use App\Http\Controllers\MatrixOtController;
use App\Http\Controllers\MatrixPoController;
use App\Http\Controllers\CourseExceptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ErrorController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AppDemandController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\EisotNormController;

use App\Http\Controllers\TeacherIncapacityPeriodController;
use App\Http\Controllers\ScheduleController;

use App\Models\Booking;

// Маршруты для аутентификации
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\ProfileController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    // return view('welcome');
    return redirect('/dashboard');
});

Route::get('/sso', function () {
    session()->forget('sso_disabled');
    if (Auth::check()) {
        return redirect()->intended('/dashboard');
    }

    return redirect()->route('login');
})->name('sso');


//Экспорт, тест
Route::get('/test-export', function () {
    $export = new \App\Exports\UsersExport();
    $users = $export->collection();
    return response()->json([
        'total' => $users->count(),
        'users' => $users->take(3)->map(function ($u) {
            return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email];
        })
    ]);
});

// ==========================================
// Маршруты аутентификации (Breeze)
// ==========================================
Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    // Маршруты для email подтверждения
    Route::get('verify-email', [EmailVerificationPromptController::class, '__invoke'])->name('verification.notice');
    Route::get('verify-email/{id}/{hash}', [VerifyEmailController::class, '__invoke'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // Подтверждение пароля
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    // Обновление пароля
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    // Выход
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Профиль
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Dashboard
    // Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');


    // ==========================================
    // Пути заявок
    // ==========================================
    Route::resource('course-exceptions', CourseExceptionController::class);

    Route::get('/api/request-employees-count/{requestId}', function ($requestId) {
        $count = \App\Models\RequestEmployee::where('request_id', $requestId)->count();
        return response()->json(['count' => $count]);
    });
});

// Получение занятых аудиторий на период
Route::get('/api/available-audiences', function (Illuminate\Http\Request $request) {
    $startDate = $request->get('start_date');
    $endDate = $request->get('end_date');
    
    $query = App\Models\Booking::where(function ($query) use ($startDate, $endDate) {
        $query->whereBetween('start_date', [$startDate, $endDate])
              ->orWhereBetween('end_date', [$startDate, $endDate])
              ->orWhere(function ($query) use ($startDate, $endDate) {
                  $query->where('start_date', '<=', $startDate)
                        ->where('end_date', '>=', $endDate);
              });
    });
    
    return $query->pluck('audience_id');
});


// Проверка доступности преподавателя на дату
// Получение занятых преподавателей на период
Route::get('/api/available-teachers', function (Illuminate\Http\Request $request) {
    $startDate = $request->get('start_date');
    $endDate = $request->get('end_date');
    
    $query = App\Models\Booking::where(function ($query) use ($startDate, $endDate) {
        $query->whereBetween('start_date', [$startDate, $endDate])
              ->orWhereBetween('end_date', [$startDate, $endDate])
              ->orWhere(function ($query) use ($startDate, $endDate) {
                  $query->where('start_date', '<=', $startDate)
                        ->where('end_date', '>=', $endDate);
              });
    });
    
    return $query->pluck('teacher_id');
});


//Импорт сотрудников из SAP (xls)
Route::post('all-users-sap/import', [AllUserSapController::class, 'import'])->name('all-users-sap.import');
Route::delete('all-users-sap/{allUserSap}/delete', [AllUserSapController::class, 'destroy'])->name('all-users-sap.delete');

Route::resource('all-users-sap', AllUserSapController::class)->parameters([
    'all-users-sap' => 'allUserSap'
]);

// Route::post('requests/send-to-ooo', [RequestController::class, 'sendToOoo'])->name('requests.send-to-ooo');

Route::resource('requests', RequestController::class)->middleware('auth');

Route::put('requests/{request}/update-curator', [RequestController::class, 'updateCurator'])
    ->name('requests.update-curator')
    ->middleware('auth');


Route::post('requests/{id}/request-unlock', [RequestController::class, 'requestUnlock'])
    ->name('requests.request-unlock')
    ->middleware('auth');

Route::get('requests/{id}/unlock', [RequestController::class, 'unlock'])->name('requests.unlock');

Route::get('requests/export-form', [RequestController::class, 'exportForm'])->name('requests.export-form');

// Роут для экспорта отчета в Excel
Route::get('/protocols/{id?}/export-excel', [ProtocolController::class, 'exportExcel'])
    ->name('protocols.export-excel');
Route::get('/protocols/{id}/export-yukos', [ProtocolController::class, 'exportYukos'])
    ->name('protocols.export-yukos');



// История изменений заявки
Route::get('requests/{request}/history', [RequestController::class, 'history'])->name('requests.history');
Route::post('requests/{request}/history/{activity}/rollback', [RequestController::class, 'rollback'])->name('requests.rollback');

// Маршруты для сотрудников заявки
Route::prefix('request-employees')->name('request-employees.')->group(function () {
    Route::get('{requestId}', [RequestEmployeeController::class, 'index'])->name('index');
    Route::post('{requestId}', [RequestEmployeeController::class, 'store'])->name('store');
    Route::post('{requestId}/bulk', [RequestEmployeeController::class, 'storeBulk'])->name('store-bulk'); // Пакетное
    Route::put('{requestId}/{employeeId}', [RequestEmployeeController::class, 'update'])->name('update');
    Route::delete('{requestId}/{employeeId}', [RequestEmployeeController::class, 'destroy'])->name('destroy');
});

// Протоколы
Route::resource('protocols', ProtocolController::class);
Route::get('/protocols', [ProtocolController::class, 'index'])->name('protocols.index');
Route::get('/protocols/{id}/json', [ProtocolController::class, 'getJson'])->name('protocols.json');
Route::get('/protocols/{id}/report/create', [ProtocolController::class, 'createReport'])->name('protocols.report.create');
//Route::post('/protocols/export-excel', [ProtocolController::class, 'exportExcel'])->name('protocols.export-excel');
Route::post('/protocols/report/store', [ProtocolController::class, 'storeReport'])->name('protocols.report.store');
Route::post('/protocols/{id}/create-child-eisot', [ProtocolController::class, 'createChildEisotProtocol'])
    ->name('protocols.create-child-eisot');

Route::get('/protocols/{id}/export-mintrud', [ProtocolController::class, 'exportMintrudTemplate'])
    ->name('protocols.export-mintrud');

Route::post('/protocols/import-mintrud', [ProtocolController::class, 'importMintrudRegistry'])
    ->name('protocols.import-mintrud');

Route::post('/protocols/{id}/import-test-results', [App\Http\Controllers\ProtocolController::class, 'importTestResults'])
    ->name('protocols.import-test-results');




// Поиск по номеру договора (Orders)
Route::get('/api/orders/search', [ProtocolController::class, 'searchOrders'])->name('api.orders.search');

Route::get('/bookings', function () {
    return view('bookings.index');
})->name('bookings.index');

// Маршруты для матриц
Route::get('/api/courses-by-provider', [\App\Http\Controllers\Api\CourseController::class, 'getByProvider'])
    ->name('api.courses.by-provider')
    ->middleware('auth');

// Сохранение нового курса
Route::post('/api/courses', [CourseController::class, 'store'])
    ->name('api.courses.store')
    ->middleware('auth');


Route::prefix('matrices')->name('matrices.')->group(function () {
    Route::resource('courses', MatrixCourseController::class);
    Route::resource('dpo', MatrixDpoController::class)->parameters(['dpo' => 'matrixDpo']);
    Route::resource('ot', MatrixOtController::class)->parameters(['ot' => 'matrixOt']);
    Route::resource('po', MatrixPoController::class);
});

Route::prefix('eisot')->name('eisot.')->group(function () {
    Route::get('/norms', [EisotNormController::class, 'index'])->name('norms.index');
    Route::post('/norms/upload-init', [EisotNormController::class, 'uploadInit'])->name('norms.upload-init');
    Route::post('/norms/import-step', [EisotNormController::class, 'importStep'])->name('norms.import-step');
    Route::patch('/norms/{id}/toggle', [EisotNormController::class, 'toggleEisot'])->name('norms.toggle');
});


Route::get('/matrices', [MatrixController::class, 'index'])->name('matrices.index');
Route::post('/matrices/import', [MatrixController::class, 'import'])->name('matrices.import');


// Справочники
Route::prefix('directories')->name('directories.')->group(function () {
    Route::get('/', [DirectoryController::class, 'index'])->name('index');
    Route::get('reasons-non-certification', [DirectoryController::class, 'reasonsNonCertification'])->name('reasons-non-certification');
    Route::get('reasons-non-certification', [DirectoryController::class, 'reasonsNonCertification'])->name('reasons-non-certification');
    Route::post('reasons-non-certification', [DirectoryController::class, 'storeReason'])->name('reasons-non-certification.store');
    Route::put('reasons-non-certification/{id}/update', [DirectoryController::class, 'updateReason'])->name('reasons-non-certification.update');
    Route::delete('reasons-non-certification/{id}', [DirectoryController::class, 'destroyReason'])->name('reasons-non-certification.destroy');

    Route::resource('providers', RequestsProviderController::class);
    Route::get('courses', [DirectoryController::class, 'courses'])->name('courses');
    Route::get('cities', [DirectoryController::class, 'cities'])->name('cities');
    Route::resource('professions', RequestsProfessionController::class);
    Route::get('qualifications', [DirectoryController::class, 'qualifications'])->name('qualifications');
    Route::get('employees', [DirectoryController::class, 'employees'])->name('employees');
    Route::get('departments', [DirectoryController::class, 'departments'])->name('departments');
    Route::resource('learning-types', RequestsLearningTypeController::class);
    Route::get('reasons-rejection', [DirectoryController::class, 'reasonsRejection'])->name('reasons-rejection');
    Route::get('categories', [DirectoryController::class, 'categories'])->name('categories');
    
    Route::get('document-types', [DirectoryController::class, 'documentTypes'])->name('document-types');
    Route::post('document-types', [DirectoryController::class, 'storeDocumentType'])->name('document-types.store');
    Route::put('document-types/{id}/update', [DirectoryController::class, 'updateDocumentType'])->name('document-types.update');
    Route::delete('document-types/{id}', [DirectoryController::class, 'destroyDocumentType'])->name('document-types.destroy');

    Route::get('training-type', [DirectoryController::class, 'trainingType'])->name('training-type');
    Route::get('course-authors', [DirectoryController::class, 'courseAuthors'])->name('course-authors');
    Route::get('training-directions', [DirectoryController::class, 'trainingDirections'])->name('training-directions');
    Route::get('cost-allocation', [DirectoryController::class, 'costAllocation'])->name('cost-allocation');
    Route::get('orders', [DirectoryController::class, 'orders'])->name('orders');
    Route::resource('learn-reasons', RequestsLearnReasonController::class);
    Route::get('contracts', [DirectoryController::class, 'contracts'])->name('contracts');
    Route::resource('disciplines', RequestsDisciplineController::class);
    Route::get('training-assessment-type', [DirectoryController::class, 'trainingAssessmentType'])->name('training-assessment-type');
    Route::resource('learning-resources', RequestsLearningResourceController::class);
    Route::resource('events-type', RequestsEventsTypeController::class);
    Route::resource('teachers', RequestsTeachersController::class);
    Route::resource('audiences', RequestsAudienceController::class);
    Route::resource('curators', RequestsCuratorController::class);
    Route::get('absence-types', [DirectoryController::class, 'absenceTypes'])->name('absence-types');

    // Teachers Incapacity Period
Route::resource('teacher-incapacity', TeacherIncapacityPeriodController::class)->parameters([
    'teacher_incapacity' => 'period'
]);


    // Города
    Route::resource('cities', RequestsCityController::class);

    // Курсы
    Route::resource('courses', RequestsCourseController::class);
});

// Расписания
Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule.index');

// Отчеты
Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('auditorium-load', [ReportController::class, 'auditoriumLoad'])->name('auditorium-load');
    Route::get('training-journal', [ReportController::class, 'trainingJournal'])->name('training-journal');
    Route::get('certificate-register', [ReportController::class, 'certificateRegister'])->name('certificate-register');
    Route::get('certificate-print', [ReportController::class, 'certificatePrint'])->name('certificate-print');
});

// Административная
Route::prefix('admin')->name('admin.')->group(function () {
    Route::resource('users', UserController::class);
    Route::get('users/export', [UserController::class, 'export'])->name('users.export');
    Route::post('users/export-selected', [UserController::class, 'exportSelected'])->name('users.export-selected');
    Route::get('technical-task', [AdminController::class, 'technicalTask'])->name('technical-task');
    Route::get('notifications', [AdminController::class, 'notifications'])->name('notifications');
    Route::get('global-settings', [AdminController::class, 'globalSettings'])->name('global-settings');
    Route::resource('users', UserController::class)->middleware('permission:view_users|create_users|edit_users|delete_users');
});

// Ошибки
Route::prefix('errors')->name('errors.')->group(function () {
    Route::get('/', [ErrorController::class, 'index'])->name('index');
    Route::get('create', [ErrorController::class, 'create'])->name('create');
    Route::get('non-certified', [ErrorController::class, 'nonCertified'])->name('non-certified');
    Route::get('analysis', [ErrorController::class, 'analysis'])->name('analysis');
    Route::get('help-admin', [ErrorController::class, 'helpAdmin'])->name('help-admin');
    Route::get('help-muo', [ErrorController::class, 'helpMuo'])->name('help-muo');
    Route::get('help-srp', [ErrorController::class, 'helpSrp'])->name('help-srp');
    Route::get('help-sumo', [ErrorController::class, 'helpSumo'])->name('help-sumo');
});



Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth'])
    ->name('dashboard');


// Route::resource('requests', RequestController::class);
// Route::get('requests/export-form', [RequestController::class, 'exportForm'])->name('requests.export-form');
// Route::get('/bookings', function () {
//     return view('bookings.index');
// })->name('bookings.index');
Route::get('/demands', [AppDemandController::class, 'index'])->name('demands.index');
Route::get('/demands/{id}', [AppDemandController::class, 'show'])->name('demands.show');

Route::post('/send-demand-to-ooo', [RequestController::class, 'sendToOoo'])->name('requests.send-to-ooo');
