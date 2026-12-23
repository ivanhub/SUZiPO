<?php
// app/Services/CourseService.php

namespace App\Services;

use App\Models\CoursesUrp;
use App\Models\MatrixCourse;
use App\Models\MatrixDpo;
use App\Models\MatrixOt;
use App\Models\MatrixPo;
use Illuminate\Support\Collection;

final class CourseService
{
    /** ID провайдеров Учебный центр ООО «РН-Юганскнефтегаз» */
    private const array RN_YUGANSK_PROVIDER_IDS = [91, 92];

    /**
     * Получить курсы в зависимости от провайдера
     */
    public function getCoursesByProvider(?int $providerId): Collection
    {
        if ($providerId === null) {
            return collect();
        }

        // Если выбран Учебный центр ООО «РН-Юганскнефтегаз» — грузим из matrix-таблиц
        if (in_array($providerId, self::RN_YUGANSK_PROVIDER_IDS, true)) {
            return $this->getMatrixCourses();
        }

        // Иначе — из справочника courses_urp
        return $this->getUrpCourses();
    }

    /**
     * Получить курсы из matrix-таблиц
     */
    private function getMatrixCourses(): Collection
    {
        $courses = collect();

        // matrix_courses (matrix_num = 3)
        $courses = $courses->merge(
            MatrixCourse::query()
                ->whereNotNull('program_name')
                ->get()
                ->map(fn($course) => [
                    'name' => $course->program_name,
                    'matrix_num' => 3,
                    'hours' => $course->hours,
                    'theory_hours' => ($course->fulltime_theory_hours ?? 0) + ($course->distance_theory_hours ?? 0),
                    'self_study_hours' => null,
                    'practice_hours' => ($course->fulltime_practice_hours ?? 0) + ($course->distance_practice_hours ?? 0),
                    'rank' => $course->rank,
                    'audience' => $this->parseAudience($course->audience),
                ])
        );

        // matrix_dpo (matrix_num = 1)
        $courses = $courses->merge(
            MatrixDpo::query()
                ->whereNotNull('program_name')
                ->get()
                ->map(fn($course) => [
                    'name' => $course->program_name,
                    'matrix_num' => 1,
                    'hours' => $course->hours,
                    'theory_hours' => ($course->fulltime_theory_hours ?? 0) + ($course->distance_theory_hours ?? 0),
                    'self_study_hours' => null,
                    'practice_hours' => ($course->fulltime_practice_hours ?? 0) + ($course->distance_practice_hours ?? 0),
                    'rank' => $course->rank,
                    'audience' => $this->parseAudience($course->audience),
                ])
        );

        // matrix_ot (matrix_num = 4)
        $courses = $courses->merge(
            MatrixOt::query()
                ->whereNotNull('program_name')
                ->get()
                ->map(fn($course) => [
                    'name' => $course->program_name,
                    'matrix_num' => 4,
                    'hours' => $course->hours,
                    'theory_hours' => ($course->fulltime_theory_hours ?? 0) + ($course->distance_theory_hours ?? 0),
                    'self_study_hours' => null,
                    'practice_hours' => ($course->fulltime_practice_hours ?? 0) + ($course->distance_practice_hours ?? 0),
                    'rank' => $course->rank,
                    'audience' => $this->parseAudience($course->audience),
                ])
        );

        // matrix_po (matrix_num = 2)
        $courses = $courses->merge(
            MatrixPo::query()
                ->whereNotNull('program_name')
                ->get()
                ->map(fn($course) => [
                    'name' => $course->program_name,
                    'matrix_num' => 2,
                    'hours' => $course->hours,
                    'theory_hours' => ($course->fulltime_theory_hours ?? 0) + ($course->distance_theory_hours ?? 0),
                    'self_study_hours' => null,
                    'practice_hours' => ($course->fulltime_practice_hours ?? 0) + ($course->distance_practice_hours ?? 0),
                    'rank' => $course->rank,
                    'audience' => $this->parseAudience($course->audience),
                ])
        );

        // Убираем дубликаты и null, сортируем
        return $courses
            ->filter()
            ->unique('name')
            ->sortBy('name')
            ->values();
    }

    /**
     * Получить курсы из справочника courses_urp
     */
    private function getUrpCourses(): Collection
    {
        return CoursesUrp::query()
            ->whereNotNull('name')
            ->get()
            ->map(fn($course) => [
                'name' => $course->name,
                'matrix_num' => 5,
                'hours' => null,
                'theory_hours' => null,
                'self_study_hours' => null,
                'practice_hours' => null,
                'rank' => null,
                'audience' => [],
            ])
            ->unique('name')
            ->sortBy('name')
            ->values();
    }

    /**
     * Парсим аудитории из строки матрицы
     * "4202\n1215\n1216\n1217" → ["4202", "1215", "1216", "1217"]
     */
    private function parseAudience(?string $audience): array
    {
        if (empty($audience)) {
            return [];
        }

        // Разделяем по переносу строки, запятой или точке с запятой
        $items = preg_split('/[\n\r,;]+/', $audience);

        // Убираем пустые значения и пробелы
        return array_values(array_filter(array_map('trim', $items), fn($item) => $item !== ''));
    }
}