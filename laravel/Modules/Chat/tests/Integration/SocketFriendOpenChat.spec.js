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

describe('Тест 2 — SocketManager.vue: ветка «Сообщение от друга» (чат открыт)', () => {
    it('принимает функцию ack от server.js, отвечает ack({ status: 3 }) и добавляет сообщение в открытый чат', async () => {
        const senderAuth = await loginUser('admin@mail.ru');
        const receiverAuth = await loginUser('ulia@mail.ru');
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });

        // Монтируем SocketManager.vue от лица ПОЛУЧАТЕЛЯ
        window.authUser = receiverAuth.user;
        window.apiToken = receiverAuth.token;

        const pinia = createPinia();
        setActivePinia(pinia);
        const messagesStore = useMessagesStore(pinia);
        const userStore = useUserStore(pinia);

        // Узнаём chat_id диалога по listing_id = 1, чтобы пометить именно этот чат открытым
        const usersRes = await nodeHttp.get(`${API_URL}/api/users`, {
            headers: {
                Authorization: `Bearer ${receiverAuth.token}`,
                Accept: 'application/json',
            },
        });
        const targetChat = (usersRes.data?.data || []).find(
            (u) => Number(u.id) === Number(senderAuth.user.id) && Number(u.listing_id) === 1
        );
        expect(targetChat?.chat_id).toBeTruthy();

        // Чат именно по этому объявлению ОТКРЫТ
        messagesStore.setIsOpen(targetChat.chat_id);

        const wrapper = mount(SocketManager, {
            props: { isReady: true },
            global: { plugins: [pinia] },
        });

        const recipientSocket = getSocket();
        const { socket: senderSocket, ready: senderReady } = connectRawSocket(senderAuth);

        let ackArrivedAsFunction = false;
        recipientSocket.onAny((eventName, payload, ackFn) => {
            if (eventName === 'laravel_database_action:privat' && payload?.message?.uuid?.startsWith('test-send-msg-open-')) {
                ackArrivedAsFunction = typeof ackFn === 'function';
            }
        });

        try {
            await Promise.all([waitMountedSocketReady(recipientSocket), senderReady]);

            const testUuid = `test-send-msg-open-${Date.now()}`;

            const senderFeedbackPromise = new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error('Отправитель не получил status=3 при открытом чате')), 5000);
                senderSocket.on('laravel_database_action:privat', (payload) => {
                    if (payload?.message?.uuid === testUuid && Number(payload?.message?.status) === 3) {
                        clearTimeout(timer);
                        resolve(payload);
                    }
                });
            });

            const postRes = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: testUuid,
                    text: 'Проверка сообщения от друга при открытом чате',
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

            // 2. SocketManager.vue вернул status=3, добавил сообщение в открытый чат и не увеличивал непрочитанные
            expect(Number(senderFeedback.message.status)).toBe(3);
            expect(messagesStore.selectedMessages.some((m) => m.uuid === testUuid)).toBe(true);
            expect(userStore.totalUnread).toBe(0);

            // Дожидаемся завершения записи status=3 в Redis через /api/ping_success
            let redisStatus = null;
            const deadline = Date.now() + 3000;
            while (Date.now() < deadline) {
                redisStatus = await cmdRedis.get(`laravel_database_msg_status:${msgId}`);
                if (redisStatus === '3') break;
                await new Promise((r) => setTimeout(r, 100));
            }
            expect(redisStatus).toBe('3');

            await cmdRedis.setex(
                'laravel_database_send_msg:meta',
                60,
                JSON.stringify({ uuid: testUuid, expected_db_status: 3 })
            );
        } finally {
            wrapper.unmount();
            disconnectSocket();
            senderSocket.disconnect();
            await cmdRedis.quit();
        }
    });
});
