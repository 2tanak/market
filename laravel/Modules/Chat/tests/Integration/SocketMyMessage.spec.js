import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import Redis from 'ioredis';

import SocketManager from '@socket/SocketManager.vue';
import { getSocket, disconnectSocket } from '@base/socketService';
import useMessagesStore from '@chat/stores/MessagesStore';
import {
    API_URL,
    REDIS_PORT,
    nodeHttp,
    loginUser,
    connectRawSocket,
    waitMountedSocketReady,
} from './helpers/vitestChatHelper.js';

describe('Тест 1 — SocketManager.vue: ветка «Моё сообщение» (sender_id == userId)', () => {
    it('обновляет статус моего сообщения в MessagesStore при доставке (status=2) и прочтении (messages_read -> status=3)', async () => {
        const myAuth = await loginUser('admin@mail.ru');
        const friendAuth = await loginUser('ulia@mail.ru');
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });

        // Монтируем SocketManager.vue от лица ОТПРАВИТЕЛЯ («Я»)
        window.authUser = myAuth.user;
        window.apiToken = myAuth.token;

        const pinia = createPinia();
        setActivePinia(pinia);
        const messagesStore = useMessagesStore(pinia);

        const wrapper = mount(SocketManager, {
            props: { isReady: true },
            global: { plugins: [pinia] },
        });

        const mySocket = getSocket();
        const { socket: friendSocket, ready: friendReady } = connectRawSocket(friendAuth);

        try {
            await Promise.all([waitMountedSocketReady(mySocket), friendReady]);

            const testUuid = `test-send-msg-my-${Date.now()}`;

            // Как в Chat.vue: кладём оптимистичное сообщение со status=1 в стор перед отправкой
            messagesStore.setMessage({
                uuid: testUuid,
                channels: 'action',
                text: 'Проверка ветки Моё сообщение',
                status: 1,
                sender_id: myAuth.user.id,
                seller_id: friendAuth.user.id,
                created_at: new Date().toISOString(),
            });

            // Вспомогательный сокет друга подтверждает получение ack({ status: 2 })
            friendSocket.on('laravel_database_action:privat', (payload, ack) => {
                if (payload?.message?.uuid === testUuid && typeof ack === 'function') {
                    ack({ status: 2 });
                }
            });

            const postRes = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: testUuid,
                    text: 'Проверка ветки Моё сообщение',
                    listing_id: 1,
                    seller_id: friendAuth.user.id,
                },
                {
                    headers: {
                        Authorization: `Bearer ${myAuth.token}`,
                        Accept: 'application/json',
                    },
                }
            );

            expect(postRes.status).toBe(200);
            const msgId = postRes.data?.message?.id;
            const chatId = postRes.data?.message?.chat_id;

            // 1. Ждём срабатывания updateMessageStatus в ветке «Моё сообщение» (status: 1 -> 2 и запись server_id)
            const deadlineDelivered = Date.now() + 4000;
            while (Date.now() < deadlineDelivered) {
                const msg = messagesStore.selectedMessages.find((m) => m.uuid === testUuid);
                if (msg?.status === 2 && msg?.server_id === msgId) break;
                await new Promise((r) => setTimeout(r, 50));
            }

            const afterDelivered = messagesStore.selectedMessages.find((m) => m.uuid === testUuid);
            expect(afterDelivered?.status).toBe(2);
            expect(afterDelivered?.server_id).toBe(msgId);

            // 2. Друг помечает сообщение прочитанным (/api/mark-as-read -> event_type: 'messages_read')
            const readRes = await nodeHttp.post(
                `${API_URL}/api/mark-as-read`,
                {
                    sender_id: myAuth.user.id,
                    chat_id: chatId,
                    message_ids: [msgId],
                    status: 3,
                    channels: 'action',
                },
                {
                    headers: {
                        Authorization: `Bearer ${friendAuth.token}`,
                        Accept: 'application/json',
                    },
                }
            );
            expect(readRes.status).toBe(200);

            // Ждём срабатывания updateMessagesStatus в ветке «Моё сообщение» (status: 2 -> 3)
            const deadlineRead = Date.now() + 4000;
            while (Date.now() < deadlineRead) {
                const msg = messagesStore.selectedMessages.find((m) => m.uuid === testUuid);
                if (msg?.status === 3) break;
                await new Promise((r) => setTimeout(r, 50));
            }

            const afterRead = messagesStore.selectedMessages.find((m) => m.uuid === testUuid);
            expect(afterRead?.status).toBe(3);

            await cmdRedis.setex(
                'laravel_database_send_msg:meta',
                60,
                JSON.stringify({ uuid: testUuid, expected_db_status: 3 })
            );
        } finally {
            wrapper.unmount();
            disconnectSocket();
            friendSocket.disconnect();
            await cmdRedis.quit();
        }
    });
});
