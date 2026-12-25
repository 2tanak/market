import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { nextTick } from 'vue';

import SocketManager from '@socket/SocketManager.vue';
import Chat from '@chat/components/Chat.vue';
import { getSocket, disconnectSocket } from '@base/socketService';
import useUserStore from '@chat/stores/userStore';
import useOnlineStore from '@chat/stores/onlineStore';
import { switchOnlineStatus } from '@chat/composables/useOnlineStatus';
import {
    loginUser,
    connectRawSocket,
    waitMountedSocketReady,
} from './helpers/vitestChatHelper.js';

describe('Тест 1 — Онлайн-статус: имитация Юлии в сети и получение ответа status_update (online)', () => {
    it('отправляет статус online от Юлии через switchOnlineStatus и обновляет её статус на «в сети» у получателя', async () => {
        const adminAuth = await loginUser('admin@mail.ru');
        const uliaAuth = await loginUser('ulia@mail.ru');

        // Настраиваем клиент наблюдателя (admin@mail.ru), у которого открыт диалог с Юлией
        window.authUser = adminAuth.user;
        window.apiToken = adminAuth.token;

        const adminPinia = createPinia();
        setActivePinia(adminPinia);
        const userStore = useUserStore(adminPinia);

        userStore.setUsers([
            {
                ...uliaAuth.user,
                online: 'offline',
                typing: false,
            },
        ]);
        userStore.setUser(userStore.users[0]);

        const socketWrapper = mount(SocketManager, {
            props: { isReady: true },
            global: { plugins: [adminPinia] },
        });
        const chatWrapper = mount(Chat, {
            global: { plugins: [adminPinia] },
        });

        const adminSocket = getSocket();
        const { socket: uliaSocket, ready: uliaReady } = connectRawSocket(uliaAuth);

        // Отдельный стор активности для имитации клиентской сессии Юлии
        const uliaPinia = createPinia();
        const uliaOnlineStore = useOnlineStore(uliaPinia);

        try {
            await Promise.all([waitMountedSocketReady(adminSocket), uliaReady]);

            expect(userStore.user_partner.online).toBe('offline');
            expect(chatWrapper.find('.user-status').text()).toBe('был(а) недавно');

            const statusOnlinePromise = new Promise((resolve, reject) => {
                const timer = setTimeout(
                    () => reject(new Error('Не получен ответ status_update (online) от server.js для Юлии')),
                    5000
                );
                adminSocket.on('status_update', (data) => {
                    if (Number(data?.userId) === Number(uliaAuth.user.id) && data?.status === 'online') {
                        clearTimeout(timer);
                        resolve(data);
                    }
                });
            });

            // Имитируем активность Юлии: отправка socket.emit('status', 'online')
            switchOnlineStatus(uliaSocket, uliaOnlineStore);
            expect(uliaOnlineStore.isOnline).toBe(true);

            const response = await statusOnlinePromise;
            await nextTick();

            // Проверяем ответ от server.js и реакцию стора + шапки Chat.vue
            expect(Number(response.userId)).toBe(uliaAuth.user.id);
            expect(response.status).toBe('online');
            expect(response.lastSeen).toBeNull();

            expect(userStore.users[0].online).toBe('online');
            expect(userStore.user_partner.online).toBe('online');
            expect(chatWrapper.find('.user-status').text()).toBe('в сети');
        } finally {
            uliaOnlineStore.clearGlobalTimer();
            chatWrapper.unmount();
            socketWrapper.unmount();
            disconnectSocket();
            uliaSocket.disconnect();
        }
    });
});
