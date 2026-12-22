function initBookingCalendar() {
    const calendarEl = document.getElementById('booking-calendar');
    
    // Если элемент не найден или календарь уже инициализирован — выходим
    if (!calendarEl || calendarEl.dataset.calendarInitialized) {
        return false;
    }
    
    // Если FullCalendar не загрузился — выходим
    if (typeof FullCalendar === 'undefined') {
        console.error('FullCalendar не загрузился');
        return false;
    }
    
    // Получаем данные
    let bookings = [];
    try {
        bookings = JSON.parse(calendarEl.dataset.bookings || '[]');
    } catch (e) {
        console.error('Ошибка при разборе данных:', e);
        bookings = [];
    }
    
    // Создаём календарь
    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        locale: 'ru',
        firstDay: 1,
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
//    right: 'dayGridYear,dayGridMonth,dayGridWeek,dayGridDay'
right: 'multiMonthYear,dayGridMonth,dayGridWeek,dayGridDay'
        },
        buttonText: {
            today: 'Сегодня',
            year: 'Год',
            month: 'Месяц',
            week: 'Неделя',
            day: 'День'
        },
        views: {
   multiMonthYear: {
        multiMonthMaxColumns: 3, // по 3 месяца в ряд (4 ряда = весь год)
        multiMonthTitleFormat: { month: 'long' } // заголовки: "Январь", "Февраль"...
    }
        },
        height: 'auto',
        expandRows: true,
        events: bookings,
        
        eventDidMount: function(info) {
            const event = info.event;
            info.el.title = `${event.extendedProps.teacher} - ${event.extendedProps.audience}`;
            info.el.style.backgroundColor = event.backgroundColor || '#6b7280';
            info.el.style.borderColor = event.borderColor || '#4b5563';
            info.el.style.color = event.textColor || '#ffffff';
            info.el.style.cursor = 'pointer';
            info.el.style.padding = '4px 8px';
            info.el.style.borderRadius = '4px';
            info.el.style.fontSize = '12px';

            // Также задаём цвет текста внутренним элементам FullCalendar
            const titleEl = info.el.querySelector('.fc-event-title, .fc-event-main');
            if (titleEl) {
                titleEl.style.color = event.textColor || '#ffffff';
            }
        },
        
        eventClick: function(info) {
            if (info.event.url) {
                info.jsEvent.preventDefault();
                window.location.href = info.event.url;
            }
        },
        
        dateClick: function(info) {
            const url = '/admin/bookings/create?date=' + info.dateStr;
            window.location.href = url;
        }
    });
    
    calendar.render();
    calendarEl.dataset.calendarInitialized = 'true';
    console.log('Календарь отрисован!');
    return true;
}

// Используем MutationObserver для отслеживания появления элемента
function waitForCalendar() {
    // Проверяем сразу
    if (initBookingCalendar()) {
        return;
    }
    
    // Наблюдаем за DOM
    const observer = new MutationObserver(function() {
        if (initBookingCalendar()) {
            observer.disconnect(); // Останавливаем наблюдатель
        }
    });
    
    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
}

// Инициализация
document.addEventListener('DOMContentLoaded', function() {
    waitForCalendar();
});

document.addEventListener('livewire:navigated', function() {
    waitForCalendar();
});
