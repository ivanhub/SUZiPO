<x-directory-table
    title="Отсутствия преподавателей"
    breadcrumb="Отсутствия преподавателей"
    indexRoute="directories.teacher-incapacity.index"
    createRoute="directories.teacher-incapacity.create"
    createLabel="+ Добавить отсутствие"
    searchPlaceholder="Поиск по преподавателю..."
    :items="$periods"
    editRoute="directories.teacher-incapacity.edit"
    destroyRoute="directories.teacher-incapacity.destroy"
    emptyText="Периоды отсутствия не найдены"
    :columns="[
        ['label' => 'ID', 'field' => 'id', 'width' => '6%', 'bold' => true],
        ['label' => 'Преподаватель', 'field' => 'teacher.fio', 'width' => '30%', 'bold' => true],
        ['label' => 'Дата начала', 'field' => 'date_start', 'width' => '16%', 'type' => 'date'],
        ['label' => 'Дата окончания', 'field' => 'date_end', 'width' => '16%', 'type' => 'date'],
        ['label' => 'Тип', 'field' => 'absence_type', 'width' => '14%'],
        ['label' => 'Дата создания', 'field' => 'created_at', 'width' => '14%', 'type' => 'date'],
    ]"
/>