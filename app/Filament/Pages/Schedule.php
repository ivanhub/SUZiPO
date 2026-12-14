<?php
// app/Filament/Pages/Schedule.php

namespace App\Filament\Pages;

use App\Models\Booking;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Concerns\HasFilters;

class Schedule extends Page implements HasTable
{
    use InteractsWithTable;

protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationLabel = 'Расписание';
    protected static ?string $title = 'Расписание';
    protected static ?string $slug = 'schedule';
    protected static ?int $navigationSort = 4;

    public function table(Table $table): Table
    {
        return $table
            ->query(Booking::query()->with(['audience', 'teacher', 'request.course', 'request.curator']))
            ->columns([
                TextColumn::make('start_date')
                    ->label('Дата начала')
                    ->date('d.m.Y')
                    ->sortable(),
                TextColumn::make('end_date')
                    ->label('Дата окончания')
                    ->date('d.m.Y')
                    ->sortable(),
                TextColumn::make('audience.number')
                    ->label('Кабинет')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('request.course.course')
                    ->label('Курс')
                    ->searchable()
                    ->limit(40),
                TextColumn::make('teacher.fio')
                    ->label('Преподаватель')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('request.curator.fio')
                    ->label('Куратор')
                    ->searchable(),
                TextColumn::make('request.curator.phone')
                    ->label('Телефон куратора')
                    ->searchable(),
                TextColumn::make('request.curator.office')
                    ->label('Кабинет куратора'),
            ])
            ->filters([
                SelectFilter::make('audience_id')
                    ->label('Аудитория')
                    ->relationship('audience', 'number')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('teacher_id')
                    ->label('Преподаватель')
                    ->relationship('teacher', 'fio')
                    ->searchable()
                    ->preload(),
                Filter::make('period')
                    ->label('Период')
                    ->form([
                        \Filament\Forms\Components\Select::make('period')
                            ->label('Период')
                            ->options([
                                'future' => 'Будущие',
                                'past' => 'Прошедшие',
                                'week' => 'Текущая неделя',
                                'month' => 'Текущий месяц',
                            ])
                            ->placeholder('Все'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when($data['period'] ?? null, function ($query, $period) {
                            return match ($period) {
                                'future' => $query->where('end_date', '>=', now()),
                                'past' => $query->where('end_date', '<', now()),
                                'week' => $query->whereBetween('start_date', [now()->startOfWeek(), now()->endOfWeek()]),
                                'month' => $query->whereBetween('start_date', [now()->startOfMonth(), now()->endOfMonth()]),
                                default => $query,
                            };
                        });
                    }),
            ])
            ->defaultSort('start_date', 'desc');
    }

    public  function getView(): string
    {
        return 'filament.pages.schedule';
    }
}