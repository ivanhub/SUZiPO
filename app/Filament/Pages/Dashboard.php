<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'СУЗиПО';
    protected static ?string $navigationLabel = 'Главная';
 public function getColumns(): int|array
    {
        return 1;
    }
}
