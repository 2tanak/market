import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import Redis from 'ioredis';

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
} from './helpers/vitestChatHelper.js';

describe('Тест 3 — SocketManager.vue: блок else (чат закрыт)', () => {
    it('принимает функцию ack от server.js, отвечает ack({ status: 2 }) и увеличивает счётчик непрочитанных в userStore', async () => {
        const senderAuth = await loginUser('admin@mail.ru');
        const receiverAuth = await loginUser('ulia@mail.ru');
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });

        // Монтируем SocketManager.vue от лица ПОЛУЧАТЕЛЯ с ЗАКРЫТЫМ чатом (isOpen === null)
        window.authUser = receiverAuth.user;
        window.apiToken = receiverAuth.token;

        const pinia = createPinia();
        setActivePinia(pinia);
        const messagesStore = useMessagesStore(pinia);
        const userStore = useUserStore(pinia);

        expect(messagesStore.isOpen).toBeNull();

        const wrapper = mount(SocketManager, {
            props: { isReady: true },
            global: { plugins: [pinia] },
        });

        const recipientSocket = getSocket();
        const { socket: senderSocket, ready: senderReady } = connectRawSocket(senderAuth);

        let ackArrivedAsFunction = false;
        recipientSocket.onAny((eventName, payload, ackFn) => {
            if (eventName === 'laravel_database_action:privat' && payload?.message?.uuid?.startsWith('test-send-msg-else-')) {
                ackArrivedAsFunction = typeof ackFn === 'function';
            }
        });

        try {
            await Promise.all([waitMountedSocketReady(recipientSocket), senderReady]);

            const testUuid = `test-send-msg-else-${Date.now()}`;

            const senderFeedbackPromise = new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error('Отправитель не получил status=2 в блоке else (чат закрыт)')), 5000);
                senderSocket.on('laravel_database_action:privat', (payload) => {
                    if (payload?.message?.uuid === testUuid && Number(payload?.message?.status) === 2) {
                        clearTimeout(timer);
                        resolve(payload);
                    }
                });
            });

            const postRes = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: testUuid,
                    text: 'Проверка блока else при закрытом чате',
                    listing_id: 1,
                    seller_id: receiverAuth.user.id,
                },
                {
                    headers: {
                        Authorization: `Bearer ${senderAuth.token}`,
                        Accept: 'application/json',
                    },
                }
            );

            expect(postRes.status).toBe(200);
            const msgId = postRes.data?.message?.id;

            const senderFeedback = await senderFeedbackPromise;

            // 1. До получателя реально дошла функция ack
            expect(ackArrivedAsFunction).toBe(true);

            // 2. Сработал блок else: ответил status=2, прибавил +1 в userStore и не клал сообщение в открытый список
            expect(Number(senderFeedback.message.status)).toBe(2);
            expect(userStore.totalUnread).toBe(1);
            expect(userStore.users[0]?.id).toBe(senderAuth.user.id);
            expect(userStore.users[0]?.unread_count).toBe(1);
            expect(userStore.users[0]?.last_message?.status).toBe(2);
            expect(messagesStore.selectedMessages).toHaveLength(0);

            // Дожидаемся завершения записи status=2 в Redis через /api/ping_success
            let redisStatus = null;
            const deadline = Date.now() + 3000;
            while (Date.now() < deadline) {
                redisStatus = await cmdRedis.get(`laravel_database_msg_status:${msgId}`);
                if (redisStatus === '2') break;
                await new Promise((r) => setTimeout(r, 100));
            }
            expect(redisStatus).toBe('2');

            await cmdRedis.setex(
                'laravel_database_send_msg:meta',
                60,
                JSON.stringify({ uuid: testUuid, expected_db_status: 2 })
            );
        } finally {
            wrapper.unmount();
            disconnectSocket();
            senderSocket.disconnect();
            await cmdRedis.quit();
        }
    });
});
