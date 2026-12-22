<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Calendar extends Page
{
    protected string $view = 'filament.pages.calendar';
    protected static bool $shouldRegisterNavigation = false;
}
