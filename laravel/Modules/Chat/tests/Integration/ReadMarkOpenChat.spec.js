import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import axios from 'axios';
import Redis from 'ioredis';

import Chat from '@chat/components/Chat.vue';
import useMessagesStore from '@chat/stores/MessagesStore';
import useUserStore from '@chat/stores/userStore';
import {
    API_URL,
    REDIS_PORT,
    nodeHttp,
    loginUser,
    connectRawSocket,
    loadFakeReadMarkUsers,
    configureGlobalAxios,
} from './helpers/vitestChatHelper.js';

describe('read-mark — Тест 1: Юлия открыла чат, сообщения прочитались и улетели со статусом 3', () => {
    it('при открытии чата в Chat.vue загружает непрочитанные сообщения и через startReadTimer отправляет POST /api/mark-as-read со status=3', async () => {
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });
        const fakeUsers = await loadFakeReadMarkUsers(cmdRedis);

        const senderAuth = await loginUser(fakeUsers.sender.email);
        const uliaAuth = await loginUser(fakeUsers.ulia.email);

        // Имитируем, что фейковая Юлия получила 2 сообщения при закрытом чате (ack status=2 -> unread_count=2 в БД)
        const { socket: uliaBgSocket, ready: uliaBgReady } = connectRawSocket(uliaAuth);
        uliaBgSocket.on('laravel_database_action:privat', (_payload, ack) => {
            if (typeof ack === 'function') {
                ack({ status: 2 });
            }
        });

        let restoreAxios = null;
        let wrapper = null;

        try {
            await uliaBgReady;

            const uuid1 = `test-read-mark-open-1-${Date.now()}`;
            const uuid2 = `test-read-mark-open-2-${Date.now()}`;

            const res1 = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: uuid1,
                    text: 'Первое непрочитанное сообщение для Юлии',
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
                    text: 'Второе непрочитанное сообщение для Юлии',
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
            const chatId = res1.data.message.chat_id;

            // Ждём, пока server.js через /api/ping_success зафиксирует status=2 в БД и Redis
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

            // Открываем интерфейс от лица фейковой Юлии
            window.authUser = uliaAuth.user;
            window.apiToken = uliaAuth.token;
            restoreAxios = configureGlobalAxios(uliaAuth.token);

            const pinia = createPinia();
            setActivePinia(pinia);
            const userStore = useUserStore(pinia);
            const messagesStore = useMessagesStore(pinia);

            await userStore.fetchUsers();
            const partnerBeforeOpen = userStore.users.find((u) => Number(u.id) === Number(senderAuth.user.id));
            expect(partnerBeforeOpen).toBeTruthy();
            expect(Number(partnerBeforeOpen.unread_count)).toBe(2);

            const postSpy = vi.spyOn(axios, 'post');

            wrapper = mount(Chat, {
                global: { plugins: [pinia] },
            });

            // Юлия кликает по диалогу и открывает чат -> срабатывают fetchAndSyncMessages() и startReadTimer() (600 мс)
            userStore.setUser(partnerBeforeOpen);

            let markReadCallIndex = -1;
            const timerDeadline = Date.now() + 4000;
            while (Date.now() < timerDeadline) {
                markReadCallIndex = postSpy.mock.calls.findIndex((call) => call[0] === '/api/mark-as-read');
                const currentPartner = userStore.users.find((u) => Number(u.id) === Number(senderAuth.user.id));
                if (markReadCallIndex !== -1 && Number(currentPartner?.unread_count) === 0) {
                    break;
                }
                await new Promise((r) => setTimeout(r, 80));
            }

            expect(markReadCallIndex).not.toBe(-1);

            const sentPayload = postSpy.mock.calls[markReadCallIndex][1];
            const httpResponse = await postSpy.mock.results[markReadCallIndex].value;

            // 1. В открытый чат загрузились сообщения собеседника
            expect(Number(messagesStore.isOpen)).toBe(Number(senderAuth.user.id));
            expect(messagesStore.selectedMessages.map((m) => m.server_id)).toEqual(
                expect.arrayContaining([msgId1, msgId2])
            );

            // 2. startReadTimer отправил в /api/mark-as-read оба сообщения со status=3
            expect(sentPayload.status).toBe(3);
            expect(Number(sentPayload.sender_id)).toBe(Number(senderAuth.user.id));
            expect(Number(sentPayload.chat_id)).toBe(Number(chatId));
            expect(sentPayload.message_ids).toEqual(expect.arrayContaining([msgId1, msgId2]));

            // 3. API MessageController::readStatus ответил 200 и подтвердил status=3
            expect(httpResponse.status).toBe(200);
            expect(httpResponse.data.status).toBe(3);
            expect(httpResponse.data.ids).toEqual(expect.arrayContaining([msgId1, msgId2]));

            // 4. Счётчик непрочитанных у Юлии сбросился в 0
            const partnerAfterRead = userStore.users.find((u) => Number(u.id) === Number(senderAuth.user.id));
            expect(Number(partnerAfterRead?.unread_count)).toBe(0);

            await cmdRedis.setex(
                'laravel_database_read_mark:meta',
                60,
                JSON.stringify({
                    message_ids: [msgId1, msgId2],
                    expected_db_status: 3,
                })
            );
        } finally {
            vi.restoreAllMocks();
            if (wrapper) wrapper.unmount();
            if (restoreAxios) restoreAxios();
            uliaBgSocket.disconnect();
            await cmdRedis.quit();
        }
    });
});
