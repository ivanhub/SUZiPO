<?php

namespace App\Filament\Pages;

use App\Models\Booking;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class Schedule extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationLabel = 'Расписание';
    protected static ?string $title = 'Расписание';
    protected static ?string $slug = 'schedule';
    protected static ?int $navigationSort = 4;
    protected string|\Filament\Support\Enums\Width|null $maxContentWidth = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(Booking::withRequests()->with(['audience', 'teacher', 'request.course', 'request.curator']))
            ->columns([
                TextColumn::make('start_date')
                    ->label('Начало')
                    ->date('d.m.y')
                    ->size('xs')
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2 whitespace-nowrap'])
                    ->sortable(),

                TextColumn::make('end_date')
                    ->label('Окончание')
                    ->date('d.m.y')
                    ->size('xs')
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2 whitespace-nowrap'])
                    ->sortable(),

                TextColumn::make('audience.number')
                    ->label('Кабинет')
                    ->size('xs')
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2'])
                    ->sortable()
                    ->searchable(),

                TextColumn::make('request.course.course')
                    ->label('Курс')
                    ->size('xs')
                    ->searchable()
                    ->limit(35)
                    ->tooltip(fn (Booking $record): ?string => $record->request?->course?->course)
                    ->wrap()
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2 max-w-[200px]']),

                TextColumn::make('teacher.fio')
                    ->label('Преподаватель')
                    ->size('xs')
                    ->sortable()
                    ->searchable()
                    ->wrap()
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2 max-w-[150px]']),

                TextColumn::make('request.curator.fio')
                    ->label('Куратор')
                    ->size('xs')
                    ->searchable()
                    ->wrap()
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2 max-w-[150px]']),

                TextColumn::make('request.curator.phone')
                    ->label('Тел. куратора')
                    ->size('xs')
                    ->searchable()
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2 whitespace-nowrap']),

                TextColumn::make('request.curator.office')
                    ->label('Каб. куратора')
                    ->size('xs')
                    ->extraHeaderAttributes(['class' => 'px-2'])
                    ->extraCellAttributes(['class' => 'px-2']),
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
                        Select::make('period')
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

    public function getView(): string
    {
        return 'filament.pages.schedule';
    }
}
