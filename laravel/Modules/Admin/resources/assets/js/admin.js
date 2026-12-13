// Переключение видимости меню профиля и языков через делегирование (сохраняет работу после Vue mount на #app)
document.addEventListener('click', (event) => {
  const dropdownMenu = document.getElementById('dropdownMenu');
  const langDropdownMenu = document.getElementById('langDropdownMenu');

  if (event.target.closest('#profileBtn') && dropdownMenu) {
    event.stopPropagation();
    langDropdownMenu?.classList.remove('active');
    dropdownMenu.classList.toggle('active');
    return;
  }

  if (event.target.closest('#langBtn') && langDropdownMenu) {
    event.stopPropagation();
    dropdownMenu?.classList.remove('active');
    langDropdownMenu.classList.toggle('active');
    return;
  }

  if (dropdownMenu && !dropdownMenu.contains(event.target)) {
    dropdownMenu.classList.remove('active');
  }

  if (langDropdownMenu && !langDropdownMenu.contains(event.target)) {
    langDropdownMenu.classList.remove('active');
  }
});


/*
document.addEventListener('DOMContentLoaded', () => {
    const burger = document.querySelector('.burger-checkbox');
    
    // Если чекбокса нет на этой странице, выходим из скрипта
    if (!burger) return;

    // 1. Проверяем сохраненное состояние при загрузке страницы
    const savedState = localStorage.getItem('burgerChecked');
    
    if (savedState !== null) {
        // Устанавливаем true или false в зависимости от того, что сохранено
        burger.checked = savedState === 'true';
    } else {
        // Если страница открыта ВПЕРВЫЕ (нет записи), делаем его CHECKED по умолчанию
        burger.checked = true; 
    }

    // 2. Слушаем клики и сохраняем новое состояние пользователя
    burger.addEventListener('change', () => {
        localStorage.setItem('burgerChecked', burger.checked);
    });
});
*/
/*--при клике по пункту меню в left баре закрываем соседнюю открытую--*/
document.addEventListener('DOMContentLoaded', () => {
    // Находим все радиокнопки меню
    const radios = document.querySelectorAll('.menu-radio');
    if (radios.length === 0) return;

    // 1. Проверяем, какой пункт был сохранен ранее
    const savedMenuId = localStorage.getItem('activeMenuId');

    if (savedMenuId && document.getElementById(savedMenuId)) {
        // Восстанавливаем сохраненный пункт
        document.getElementById(savedMenuId).checked = true;
    } else {
        // Если зашли ПЕРВЫЙ раз, принудительно открываем ПЕРВЫЙ пункт
        radios[0].checked = true;
    }

    // 2. Следим за переключением меню и сохраняем ID текущего открытого пункта
    radios.forEach(radio => {
        radio.addEventListener('change', () => {
            if (radio.checked) {
                localStorage.setItem('activeMenuId', radio.id);
            }
        });
    });
});



/*--закрываем плашку удалить/изменит у соседа (через делегирование для динамически подгружаемых списков)--*/
document.addEventListener('click', (event) => {
    const trigger = event.target.closest('.btn-action-trigger');
    const currentDropdown = trigger ? trigger.closest('.action-dropdown') : null;
    const isCurrentActive = currentDropdown ? currentDropdown.classList.contains('active') : false;

    // Закрываем все открытые меню
    document.querySelectorAll('.action-dropdown.active').forEach((dropdown) => {
        dropdown.classList.remove('active');
    });

    // Если кликнули по неактивному триггеру — открываем его меню
    if (currentDropdown && !isCurrentActive) {
        currentDropdown.classList.add('active');
    }
});
