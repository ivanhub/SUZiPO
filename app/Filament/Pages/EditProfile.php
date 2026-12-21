<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class EditProfile extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user';
    protected static ?string $navigationLabel = 'Профиль';
    protected static ?string $title = 'Мой профиль';
    protected static ?string $slug = 'profile';
    protected static ?int $navigationSort = 99;

    public ?array $data = [];

    public function mount(): void
    {
        $user = Auth::user();
        $this->form->fill([
            'name' => $user->name,
            'email' => $user->email,
            'enable_notifications' => $user->enable_notifications,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Имя')
                    ->required(),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required(),

                // Только для stsup
                Toggle::make('enable_notifications')
                    ->label('Принимаю уведомления')
                    ->visible(fn () => auth()->user()->hasRole('stsup')),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $user = Auth::user();

        $data = $this->form->getState();

        $user->name = $data['name'];
        $user->email = $data['email'];

        // Если пользователь stsup — сохраняем галочку
        if ($user->hasRole('stsup')) {
            $user->enable_notifications = $data['enable_notifications'] ?? false;
        }

        $user->save();

    // Уведомление об успешном сохранении
    \Filament\Notifications\Notification::make()
        ->title('Изменения сохранены')
        ->success()
        ->send();


        redirect()->back();
    }

    public function getView(): string
    {
        return 'filament.pages.edit-profile';
    }
}
