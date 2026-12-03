import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import Redis from 'ioredis';

import Chat from '@chat/components/Chat.vue';
import useUserStore from '@chat/stores/userStore';
import {
    API_URL,
    REDIS_PORT,
    nodeHttp,
    loginUser,
    loadFakeReadMarkUsers,
    configureGlobalAxios,
} from './helpers/vitestChatHelper.js';

describe('read-mark — Тест 3: очередь CheckMessageDelivery деактивирована после прочтения', () => {
    it('переводит стоящее в очереди сообщение из msg_status=1 в msg_status=3 при открытии чата, после чего воркер сам удаляет ключ Redis и задачу из jobs', async () => {
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });
        const fakeUsers = await loadFakeReadMarkUsers(cmdRedis);

        const senderAuth = await loginUser(fakeUsers.sender.email);
        const uliaAuth = await loginUser(fakeUsers.ulia.email);

        let chatWrapper = null;
        let restoreAxios = null;

        try {
            // 1. Фейковая Юлия ОФФЛАЙН (сокетов в user_room_{uliaId} нет) -> отправка сразу запускает очередь (/api/ping)
            const testUuid = `test-read-mark-queue-${Date.now()}`;
            const postRes = await nodeHttp.post(
                `${API_URL}/api/message`,
                {
                    uuid: testUuid,
                    text: 'Сообщение для оффлайн-Юлии (проверка деактивации очереди при прочтении)',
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

            expect(postRes.status).toBe(200);
            const msgId = postRes.data.message.id;
            const chatId = postRes.data.message.chat_id;
            const statusKey = `laravel_database_msg_status:${msgId}`;

            // Дожидаемся постановки сообщения в оффлайн-очередь (msg_status:{id} = '1')
            let queuedStatusBeforeRead = null;
            const queueStartDeadline = Date.now() + 4000;
            while (Date.now() < queueStartDeadline) {
                queuedStatusBeforeRead = await cmdRedis.get(statusKey);
                if (queuedStatusBeforeRead === '1') break;
                await new Promise((r) => setTimeout(r, 80));
            }
            expect(queuedStatusBeforeRead).toBe('1');

            // 2. Фейковая Юлия заходит в чат -> Chat.vue загружает сообщение и через startReadTimer шлёт status=3
            window.authUser = uliaAuth.user;
            window.apiToken = uliaAuth.token;
            restoreAxios = configureGlobalAxios(uliaAuth.token);

            const uliaPinia = createPinia();
            setActivePinia(uliaPinia);
            const uliaUserStore = useUserStore(uliaPinia);

            uliaUserStore.setUsers([
                {
                    id: senderAuth.user.id,
                    name: senderAuth.user.name,
                    chat_id: chatId,
                    unread_count: 1,
                },
            ]);

            chatWrapper = mount(Chat, {
                global: { plugins: [uliaPinia] },
            });

            uliaUserStore.setUser(uliaUserStore.users[0]);

            // 3. MessageController::readStatus обновляет существующий msg_status:{id} в Redis с '1' на '3'
            let statusAfterRead = null;
            const readRedisDeadline = Date.now() + 4000;
            while (Date.now() < readRedisDeadline) {
                statusAfterRead = await cmdRedis.get(statusKey);
                if (statusAfterRead === '3') break;
                await new Promise((r) => setTimeout(r, 80));
            }
            expect(statusAfterRead).toBe('3');

            // 4. Пробуждаем задачу CheckMessageDelivery в jobs без 30-секундного ожидания
            await cmdRedis.rpush('laravel_database_test7:wakeup_job', String(msgId));

            // 5. Воркер видит status=3, сам удаляет ключ msg_status:{id} из Redis и завершает задачу (удаляя её из jobs)
            let sawQueuedJob = null;
            let finalRedisStatus = '3';
            const workerStopDeadline = Date.now() + 5000;
            while (Date.now() < workerStopDeadline) {
                sawQueuedJob = await cmdRedis.get(`laravel_database_test7:saw_job:${msgId}`);
                finalRedisStatus = await cmdRedis.get(statusKey);
                if (sawQueuedJob === '1' && finalRedisStatus === null) {
                    break;
                }
                await new Promise((r) => setTimeout(r, 100));
            }

            expect(sawQueuedJob).toBe('1');
            expect(finalRedisStatus).toBeNull();

            await cmdRedis.setex(
                'laravel_database_read_mark:meta',
                60,
                JSON.stringify({
                    message_ids: [msgId],
                    expected_db_status: 3,
                })
            );
        } finally {
            await cmdRedis.setex('laravel_database_test7:done', 10, '1');
            if (chatWrapper) chatWrapper.unmount();
            if (restoreAxios) restoreAxios();
            await cmdRedis.quit();
        }
    });
});
