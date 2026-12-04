import '@base_resources/bootstrap.js'; // Подтягиваем Axios и базовые настройки
import { createApp } from 'vue';
import AdminListingCreate from './componets/AdminListingCreate.vue'; 

const app = createApp({});

// Регистрируем компонент формы объявлений
app.component('admin-listing-create', AdminListingCreate);

// Монтируем Vue на контейнер #app на страницах объявлений
app.mount('#app');