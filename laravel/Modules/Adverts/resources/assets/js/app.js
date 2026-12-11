import '@base_resources/bootstrap.js'; // Подтягиваем Axios и базовые настройки
import { createApp } from 'vue';
import AdminAdvertsFilter from './componets/AdminAdvertsFilter.vue';
import AdminListingCreate from './componets/AdminListingCreate.vue';
import AdminPropertyRooms from './componets/AdminPropertyRooms.vue';
import Features from './componets/features.vue';

const app = createApp({});

// Регистрируем компоненты админки объявлений
app.component('admin-listing-create', AdminListingCreate);
app.component('admin-adverts-filter', AdminAdvertsFilter);
app.component('admin-property-rooms', AdminPropertyRooms);
app.component('admin-features', Features);

// Монтируем Vue на контейнер #app на страницах объявлений
if (document.getElementById('app')) {
    app.mount('#app');
}
