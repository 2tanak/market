import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import Redis from 'ioredis';

import Chat from '@chat/components/Chat.vue';
import SocketManager from '@socket/SocketManager.vue';
import { getSocket, disconnectSocket } from '@base/socketService';
import useMessagesStore from '@chat/stores/MessagesStore';
import useUserStore from '@chat/stores/userStore';
import {
    API_URL,
    REDIS_PORT,
    nodeHttp,
    loginUser,
    connectRawSocket,
    waitMountedSocketReady,
    loadFakeReadMarkUsers,
    configureGlobalAxios,
} from './helpers/vitestChatHelper.js';

describe('read-mark — Тест 2: уведомление о прочтении улетело отправителю', () => {
    it('после прочтения чата Юлией доставляет отправителю event_type="messages_read" и меняет галочки в SocketManager.vue на status=3', async () => {
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });
        const fakeUsers = await loadFakeReadMarkUsers(cmdRedis);

        const senderAuth = await loginUser(fakeUsers.sender.email);
        const uliaAuth = await loginUser(fakeUsers.ulia.email);

        // Сначала доставляем 2 сообщения Юлии при закрытом чате (status=2)
        const { socket: uliaBgSocket, ready: uliaBgReady } = connectRawSocket(uliaAuth);
        uliaBgSocket.on('laravel_database_action:privat', (_payload, ack) => {
            if (typeof ack === 'function') {
                ack({ status: 2 });
            }
        });

        let senderSocketWrapper = null;
        let uliaChatWrapper = null;
        let restoreAxios = null;

        try {
            await uliaBgReady;

            const uuid1 = `test-read-mark-notify-1-${Date.now()}`;
            const uuid2 = `test-read-mark-notify-2-${Date.now()}`;

            const res1 = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: uuid1,
                    text: 'Сообщение 1 для проверки уведомления отправителю',
                    listing_id: fakeUsers.listing_id,
                    seller_id: uliaAuth.user.id,
                },
                {
                    headers: {
                        Authorization: `Bearer ${senderAuth.token}`,
                        Accept: 'application/json',
                    },
                }
            );
            const res2 = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: uuid2,
                    text: 'Сообщение 2 для проверки уведомления отправителю',
                    listing_id: fakeUsers.listing_id,
                    seller_id: uliaAuth.user.id,
                    chat_id: res1.data.message.chat_id,
                },
                {
                    headers: {
                        Authorization: `Bearer ${senderAuth.token}`,
                        Accept: 'application/json',
                    },
                }
            );

            const msgId1 = res1.data.message.id;
            const msgId2 = res2.data.message.id;

            const status2Deadline = Date.now() + 4000;
            while (Date.now() < status2Deadline) {
                const [s1, s2] = await Promise.all([
                    cmdRedis.get(`laravel_database_msg_status:${msgId1}`),
                    cmdRedis.get(`laravel_database_msg_status:${msgId2}`),
                ]);
                if (s1 === '2' && s2 === '2') break;
                await new Promise((r) => setTimeout(r, 80));
            }
            uliaBgSocket.disconnect();

            // 1. Монтируем реальный SocketManager.vue на стороне ОТПРАВИТЕЛЯ
            window.authUser = senderAuth.user;
            window.apiToken = senderAuth.token;

            const senderPinia = createPinia();
            setActivePinia(senderPinia);
            const senderMessagesStore = useMessagesStore(senderPinia);

            senderMessagesStore.setMessages([
                {
                    id: msgId2,
                    server_id: msgId2,
                    uuid: uuid2,
                    sender_id: senderAuth.user.id,
                    text: res2.data.message.text,
                    status: 2,
                },
                {
                    id: msgId1,
                    server_id: msgId1,
                    uuid: uuid1,
                    sender_id: senderAuth.user.id,
                    text: res1.data.message.text,
                    status: 2,
                },
            ]);

            senderSocketWrapper = mount(SocketManager, {
                props: { isReady: true },
                global: { plugins: [senderPinia] },
            });

            const senderSocket = getSocket();
            await waitMountedSocketReady(senderSocket);

            const readNotificationPromise = new Promise((resolve, reject) => {
                const timer = setTimeout(
                    () => reject(new Error('Отправитель не получил сокет-уведомление messages_read за 5 сек')),
                    5000
                );
                senderSocket.on('laravel_database_action:privat', (payload) => {
                    const data = payload?.message || payload;
                    if (
                        data?.event_type === 'messages_read' &&
                        Array.isArray(data?.message_ids) &&
                        data.message_ids.includes(msgId1)
                    ) {
                        clearTimeout(timer);
                        resolve(data);
                    }
                });
            });

            // 2. Фейковая Юлия открывает чат в Chat.vue -> через 600 мс улетает POST /api/mark-as-read
            window.authUser = uliaAuth.user;
            window.apiToken = uliaAuth.token;
            restoreAxios = configureGlobalAxios(uliaAuth.token);

            const uliaPinia = createPinia();
            setActivePinia(uliaPinia);
            const uliaUserStore = useUserStore(uliaPinia);
            await uliaUserStore.fetchUsers();

            uliaChatWrapper = mount(Chat, {
                global: { plugins: [uliaPinia] },
            });

            const partnerEntry = uliaUserStore.users.find((u) => Number(u.id) === Number(senderAuth.user.id));
            expect(partnerEntry).toBeTruthy();
            uliaUserStore.setUser(partnerEntry);

            // 3. Ждём прихода уведомления в комнату отправителя user_room_{senderId}
            const notification = await readNotificationPromise;

            expect(notification.event_type).toBe('messages_read');
            expect(Number(notification.status)).toBe(3);
            expect(Number(notification.sender_id)).toBe(Number(senderAuth.user.id));
            expect(Number(notification.reader_id)).toBe(Number(uliaAuth.user.id));
            expect(notification.message_ids).toEqual(expect.arrayContaining([msgId1, msgId2]));

            // 4. SocketManager.vue отправителя обновил статусы обоих сообщений в MessagesStore с 2 на 3
            const updatedMsg1 = senderMessagesStore.selectedMessages.find((m) => m.server_id === msgId1);
            const updatedMsg2 = senderMessagesStore.selectedMessages.find((m) => m.server_id === msgId2);
            expect(Number(updatedMsg1?.status)).toBe(3);
            expect(Number(updatedMsg2?.status)).toBe(3);

            await cmdRedis.setex(
                'laravel_database_read_mark:meta',
                60,
                JSON.stringify({
                    message_ids: [msgId1, msgId2],
                    expected_db_status: 3,
                })
            );
        } finally {
            if (uliaChatWrapper) uliaChatWrapper.unmount();
            if (senderSocketWrapper) senderSocketWrapper.unmount();
            disconnectSocket();
            if (restoreAxios) restoreAxios();
            uliaBgSocket.disconnect();
            await cmdRedis.quit();
        }
    });
});
