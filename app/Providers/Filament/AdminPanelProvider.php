<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Filament\Widgets\BookingCalendar;
use Filament\Support\Enums\Width;
use Filament\Support\Assets\Css;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
 // Регистрируем скрипты глобально
        FilamentAsset::register([
            Js::make('fullcalendar-core', asset('vendor/fullcalendar/core.global.min.js')),
            Js::make('fullcalendar-daygrid', asset('vendor/fullcalendar/daygrid.global.min.js')),
            Js::make('fullcalendar-interaction', asset('vendor/fullcalendar/interaction.global.min.js')),
	    Js::make('fullcalendar-multimonth', asset('vendor/fullcalendar/multimonth.global.min.js')),
            Js::make('booking-calendar', asset('vendor/fullcalendar/booking-calendar.js')),
        ]);


        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
	     ->brandName('СУЗиПО') 
	    ->maxContentWidth(Width::Full)
            ->login()
//	    ->profile()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
    \App\Filament\Pages\Dashboard::class,
//                Dashboard::class,
//		\App\Filament\Pages\Schedule::class,
//	        \App\Filament\Pages\EditProfile::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
               // FilamentInfoWidget::class,
		BookingCalendar::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
