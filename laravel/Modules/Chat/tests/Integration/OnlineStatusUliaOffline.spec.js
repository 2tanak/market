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

describe('Тест 2 — Офлайн-статус: уход Юлии в offline (по таймеру бездействия и при разрыве соединения)', () => {
    it('получает ответ status_update (offline) при засыпании таймера Юлии и при отключении её сокета', async () => {
        const adminAuth = await loginUser('admin@mail.ru');
        const uliaAuth = await loginUser('ulia@mail.ru');

        window.authUser = adminAuth.user;
        window.apiToken = adminAuth.token;

        const adminPinia = createPinia();
        setActivePinia(adminPinia);
        const userStore = useUserStore(adminPinia);

        userStore.setUsers([
            {
                ...uliaAuth.user,
                online: 'online',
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

        const uliaPinia = createPinia();
        const uliaOnlineStore = useOnlineStore(uliaPinia);
        // Уменьшаем таймер бездействия для быстрого срабатывания в тесте
        uliaOnlineStore.timeOnline = 80;

        try {
            await Promise.all([waitMountedSocketReady(adminSocket), uliaReady]);

            // =========================================================================
            // 1. Уход Юлии в offline по таймеру бездействия (socket.emit('status', 'offline'))
            // =========================================================================
            const offlineByTimerPromise = new Promise((resolve, reject) => {
                const timer = setTimeout(
                    () => reject(new Error('Не получен ответ status_update (offline) после истечения таймера Юлии')),
                    5000
                );
                const handler = (data) => {
                    if (Number(data?.userId) === Number(uliaAuth.user.id) && data?.status === 'offline') {
                        clearTimeout(timer);
                        adminSocket.off('status_update', handler);
                        resolve(data);
                    }
                };
                adminSocket.on('status_update', handler);
            });

            switchOnlineStatus(uliaSocket, uliaOnlineStore);

            const timerOfflineResponse = await offlineByTimerPromise;
            await nextTick();

            expect(uliaOnlineStore.isOnline).toBe(false);
            expect(Number(timerOfflineResponse.userId)).toBe(uliaAuth.user.id);
            expect(timerOfflineResponse.status).toBe('offline');
            expect(timerOfflineResponse.lastSeen).toBeTruthy();

            expect(userStore.users[0].online).toBe('offline');
            expect(userStore.user_partner.online).toBe('offline');
            expect(chatWrapper.find('.user-status').text()).toBe('был(а) недавно');

            // =========================================================================
            // 2. Возвращаем Юлию в сеть и проверяем уход в offline при закрытии сокета (disconnect)
            // =========================================================================
            const backOnlinePromise = new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error('Юлия не вернулась в online перед проверкой disconnect')), 5000);
                const handler = (data) => {
                    if (Number(data?.userId) === Number(uliaAuth.user.id) && data?.status === 'online') {
                        clearTimeout(timer);
                        adminSocket.off('status_update', handler);
                        resolve(data);
                    }
                };
                adminSocket.on('status_update', handler);
            });

            uliaSocket.emit('status', 'online');
            await backOnlinePromise;
            await nextTick();
            expect(userStore.user_partner.online).toBe('online');
            expect(chatWrapper.find('.user-status').text()).toBe('в сети');

            const offlineByDisconnectPromise = new Promise((resolve, reject) => {
                const timer = setTimeout(
                    () => reject(new Error('Не получен ответ status_update (offline) при disconnect сокета Юлии')),
                    5000
                );
                const handler = (data) => {
                    if (Number(data?.userId) === Number(uliaAuth.user.id) && data?.status === 'offline') {
                        clearTimeout(timer);
                        adminSocket.off('status_update', handler);
                        resolve(data);
                    }
                };
                adminSocket.on('status_update', handler);
            });

            uliaSocket.disconnect();

            const disconnectOfflineResponse = await offlineByDisconnectPromise;
            await nextTick();

            expect(Number(disconnectOfflineResponse.userId)).toBe(uliaAuth.user.id);
            expect(disconnectOfflineResponse.status).toBe('offline');
            expect(disconnectOfflineResponse.lastSeen).toBeTruthy();

            expect(userStore.users[0].online).toBe('offline');
            expect(userStore.user_partner.online).toBe('offline');
            expect(chatWrapper.find('.user-status').text()).toBe('был(а) недавно');
        } finally {
            uliaOnlineStore.clearGlobalTimer();
            chatWrapper.unmount();
            socketWrapper.unmount();
            disconnectSocket();
            if (uliaSocket.connected) {
                uliaSocket.disconnect();
            }
        }
    });
});
