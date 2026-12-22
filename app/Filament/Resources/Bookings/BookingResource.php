<?php

namespace App\Filament\Resources\Bookings;

use App\Filament\Resources\Bookings\Pages;
use App\Models\Booking;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';
    protected static ?string $navigationLabel = 'Бронирования';
    protected static ?string $pluralModelLabel = 'Бронирования';
    protected static ?string $modelLabel = 'Бронирование';
    protected static ?string $slug = 'bookings';
    protected string|\Filament\Support\Enums\Width|null $maxContentWidth = 'full';

    public static function getEloquentQuery(): Builder
    {
        return Booking::withRequests();
    }

    public static function resolveRecordRouteBinding(int|string $key, ?\Closure $modifyQuery = null): ?Model
    {
        $realId = str_starts_with((string) $key, 'booking_')
            ? (int) str_replace('booking_', '', (string) $key)
            : (int) $key;

        return Booking::where('id', $realId)->first();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                DatePicker::make('start_date')
                    ->label('Дата начала')
                    ->required()
                    ->displayFormat('d.m.Y')
                    ->native(false)
                    ->reactive()
                    ->afterStateUpdated(function (callable $get, callable $set) {
                        $set('teacher_id', null);
                        $endDate = $get('end_date');
                        $startDate = $get('start_date');
                        if ($endDate && $startDate && $endDate < $startDate) {
                            $set('end_date', $startDate);
                        }
                    }),

                DatePicker::make('end_date')
                    ->label('Дата окончания')
                    ->required()
                    ->displayFormat('d.m.Y')
                    ->native(false)
                    ->afterStateUpdated(function (callable $set) {
                        $set('teacher_id', null);
                    }),

                Select::make('audience_id')
                    ->label('Аудитория')
                    ->relationship('audience', 'number')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->reactive()
                    ->afterStateUpdated(function (callable $set) {
                        $set('teacher_id', null);
                    }),

                Select::make('teacher_id')
                    ->label('Преподаватель')
                    ->relationship('teacher', 'fio')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->reactive(),

                Select::make('status')
                    ->label('Статус')
                    ->options([
                        'active' => 'Активно',
                        'cancelled' => 'Отменено',
                        'completed' => 'Завершено',
                    ])
                    ->default('active')
                    ->required(),

                Textarea::make('notes')
                    ->label('Примечание')
                    ->maxLength(65535),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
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
                    ->label('Аудитория')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('teacher.fio')
                    ->label('Преподаватель')
                    ->sortable()
                    ->searchable()
                    ->wrap(),
                TextColumn::make('course.course')
                    ->label('Курс')
                    ->sortable()
                    ->searchable()
                    ->limit(40)
                    ->wrap(),
                BadgeColumn::make('status')
                    ->label('Статус')
                    ->colors([
                        'success' => 'active',
                        'danger' => 'cancelled',
                        'warning' => 'completed',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Активно',
                        'cancelled' => 'Отменено',
                        'completed' => 'Завершено',
                        default => $state,
                    }),
            ])
            ->filters([
                SelectFilter::make('audience_id')
                    ->relationship('audience', 'number')
                    ->label('Аудитория')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('teacher_id')
                    ->relationship('teacher', 'fio')
                    ->label('Преподаватель')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options([
                        'active' => 'Активно',
                        'cancelled' => 'Отменено',
                        'completed' => 'Завершено',
                    ]),
                SelectFilter::make('course_id')
                    ->label('Курс')
                    ->relationship('course', 'course')
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('start_date', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['audience', 'teacher', 'course']))
->actions([
                EditAction::make()
                    ->visible(fn (Booking $record): bool => empty($record->request_id) && $record->source_type === 'booking'),
                Action::make('open_request')
                    ->label('Открыть заявку')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Booking $record): string => route('requests.edit', $record->request_id ?: $record->id))
                    ->visible(fn (Booking $record): bool => !empty($record->request_id) || $record->source_type === 'request'),
                DeleteAction::make()
                    ->visible(fn (Booking $record): bool => $record->source_type === 'booking')
                    ->action(fn (Booking $record) => Booking::where('id', $record->id)->delete()),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->action(function (Collection $records) {
                            $bookingIds = $records
                                ->where('source_type', 'booking')
                                ->pluck('id');

                            if ($bookingIds->isNotEmpty()) {
                                Booking::whereIn('id', $bookingIds)->delete();
                            }
                        }),
                ]),
            ]);
    }
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBookings::route('/'),
            'create' => Pages\CreateBooking::route('/create'),
            'edit' => Pages\EditBooking::route('/{record}/edit'),
        ];
    }
}
