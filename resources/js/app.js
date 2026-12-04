import './bootstrap';
import '../sass/app.scss'; // Подключение SCSS стилей

import 'bootstrap-icons/font/bootstrap-icons.css';
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import router from './router';
import { initRightClickNewTab } from './plugins/contextMenuNewTab';
import App from './App.vue';
import { maskPhoneDirective } from './directives/maskPhone';
import { configureEcho } from '@laravel/echo-vue';
import axios from 'axios';

configureEcho({
    broadcaster: 'reverb',

    key: import.meta.env.VITE_REVERB_APP_KEY,

    wsHost: import.meta.env.VITE_REVERB_HOST,

    wsPort: Number(
        import.meta.env.VITE_REVERB_PORT || 80
    ),

    wssPort: Number(
        import.meta.env.VITE_REVERB_PORT || 443
    ),

    forceTLS: (
        import.meta.env.VITE_REVERB_SCHEME === 'https'
    ),

    enabledTransports: ['ws', 'wss'],

    authorizer: channel => ({
        authorize(socketId, callback) {
            /*
             * Получаем актуальный токен при каждой
             * авторизации приватного канала.
             */
            const token = localStorage.getItem('auth_token');

            if (!token) {
                callback(
                    new Error('Не найдена авторизация пользователя.'),
                    null
                );

                return;
            }

            axios.post(
                '/api/broadcasting/auth', {
                    socket_id: socketId,
                    channel_name: channel.name,
                }, {
                    headers: {
                        Accept: 'application/json',
                        Authorization: 'Bearer ' + token,
                    },
                }
            ).then(response => {
                callback(null, response.data);
            }).catch(error => {
                callback(error, null);
            });
        },
    }),
});

const app = createApp(App);
const pinia = createPinia();

// axios.interceptors.response.use(
//     (response) => response,
//     (error) => {
//         if (error.response?.status === 403) {
//             // Если 403 пришел от роута конкретного дела
//             if (error.config?.url?.includes('/api/applications/')) {
//                 alert('Доступ запрещен: дело относится к другому филиалу.');
//                 router.push('/requests');
//             }
//         }
//         return Promise.reject(error);
//     }
// );

app.use(pinia);
app.use(router);
app.directive('mask-phone', maskPhoneDirective);
// Инициализируем глобальное открытие по правому клику
initRightClickNewTab(router);
app.mount('#app');