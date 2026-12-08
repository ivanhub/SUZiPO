<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Таблица УПБиОТ (план обучения с ЕИСОТ)
        Schema::create('eisot_employee_norms', function (Blueprint $table) {
            $table->id();
            $table->string('workplace_id', 50)->nullable()->index();     // Ид. рабочего места
            $table->string('tab_number', 50)->nullable()->index();       // Таб. №
            $table->string('fio', 255)->nullable()->index();             // ФИО
            $table->string('workplace_name', 255)->nullable();           // Рабочее место
            $table->string('position', 255)->nullable();                 // Штатная должность
            $table->string('work_location', 255)->nullable();            // Место работы
            $table->string('competence_name', 500)->index();             // Компетенция по ПБиОТ (программа ОТ)
            $table->date('last_passed_date')->nullable();                // Дата прохождения
            $table->string('protocol_number', 100)->nullable();          // № протокола
            $table->string('competence_status', 100)->nullable();        // Статус (Просрочен, Действует и т.д.)
            $table->date('valid_until')->nullable();                     // Срок действия
            $table->string('validity_period', 100)->nullable();          // Период действия
            $table->string('training_type', 150)->nullable();            // Тип обучения/проверки знаний
            $table->date('absence_from')->nullable();                    // Отсутствие с
            $table->date('absence_to')->nullable();                      // Отсутствие по
            $table->string('absence_type', 150)->nullable();             // Вид отсутствия
            $table->date('assigned_from')->nullable();                   // Присвоен с
            $table->string('org_unit', 500)->nullable();                 // Вышестоящая ОргЕдиница
            $table->string('department_code', 100)->nullable();          // УПРАВЛЕНИЕ
            $table->string('staff_category', 100)->nullable();           // Категория (ИТР/Рабочие)
            $table->text('note')->nullable();                            // Примечание
            $table->boolean('requires_eisot')->default(false)->index();  // Наличие слова "ЕИСОТ"
            $table->string('source_sheet', 255)->nullable();             // Имя листа Excel
            $table->timestamps();

            $table->index(['tab_number', 'competence_name'], 'eisot_tab_comp_idx');
            $table->index(['workplace_id', 'tab_number'], 'eisot_wp_tab_idx');
        });


        // Маркеры ЕИСОТ в заявках на обучение
        Schema::table('requests', function (Blueprint $table) {
            if (!Schema::hasColumn('requests', 'is_eisot')) {
                $table->boolean('is_eisot')->default(false)->index();
            }
            if (!Schema::hasColumn('requests', 'parent_request_id')) {
                $table->unsignedBigInteger('parent_request_id')->nullable()->index();
            }
        });

        // Маркер ЕИСОТ у сотрудника в заявке
        Schema::table('request_employees', function (Blueprint $table) {
            if (!Schema::hasColumn('request_employees', 'is_eisot')) {
                $table->boolean('is_eisot')->default(false)->index();
            }
        });

        // Основной и дочерние протоколы ЕИСОТ в app_protocols
        Schema::table('app_protocols', function (Blueprint $table) {
            if (!Schema::hasColumn('app_protocols', 'is_eisot')) {
                $table->boolean('is_eisot')->default(false)->index();
            }
            if (!Schema::hasColumn('app_protocols', 'is_main')) {
                $table->boolean('is_main')->default(false)->index();
            }
            if (!Schema::hasColumn('app_protocols', 'parent_protocol_id')) {
                $table->integer('parent_protocol_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_protocols', function (Blueprint $table) {
            $table->dropColumn(['is_eisot', 'is_main', 'parent_protocol_id']);
        });
        Schema::table('request_employees', function (Blueprint $table) {
            $table->dropColumn(['is_eisot']);
        });
        Schema::table('requests', function (Blueprint $table) {
            $table->dropColumn(['is_eisot', 'parent_request_id']);
        });
        Schema::dropIfExists('eisot_employee_norms');
    }
};
