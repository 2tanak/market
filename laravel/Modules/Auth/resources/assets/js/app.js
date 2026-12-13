import '@base_resources/bootstrap.js';
import { createApp } from 'vue';
import AdminUsersFilter from './components/AdminUsersFilter.vue';

const app = createApp({});

app.component('admin-users-filter', AdminUsersFilter);

if (document.getElementById('app')) {
    app.mount('#app');
}
