import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import Redis from 'ioredis';

import SocketManager from '@socket/SocketManager.vue';
import { getSocket, disconnectSocket } from '@base/socketService';
import useUserStore from '@chat/stores/userStore';
import {
    REDIS_PORT,
    loadAdvertFirstMsgContext,
    loginUser,
    loginUserWithCookies,
    waitMountedSocketReady,
} from './helpers/vitestChatHelper.js';
import { openAdvertAndSendFirstMessage } from './helpers/advertFirstMsgFlow.js';

describe('advert_first_message — Тест 3: ликвидация очереди при выходе созданного второго юзера в сеть', () => {
    it('запускает очередь для первого сообщения с /advert/76, а когда второй юзер выходит в сеть — доставляет сообщение и воркер сам ликвидирует очередь', async () => {
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });
        const ctx = await loadAdvertFirstMsgContext(cmdRedis);

        // 1. Сначала в сети только покупатель; созданный второй юзер (ctx.seller) ОФФЛАЙН
        const buyerAuth = await loginUserWithCookies(ctx.buyer.email);

        let flow = null;
        let sellerSocketWrapper = null;
        const messageText = `Первое сообщение по объявлению #${ctx.listing_id} (Тест 3: ликвидация очереди)`;

        try {
            flow = await openAdvertAndSendFirstMessage({
                buyerAuth,
                seller: ctx.seller,
                listingId: ctx.listing_id,
                messageText,
            });

            const msgId = flow.msgId;
            const statusKey = `laravel_database_msg_status:${msgId}`;

            // Дожидаемся старта оффлайн-очереди (msg_status:{msgId} = '1')
            let initialQueueStatus = null;
            const queueStartDeadline = Date.now() + 5000;
            while (Date.now() < queueStartDeadline) {
                initialQueueStatus = await cmdRedis.get(statusKey);
                if (initialQueueStatus === '1') break;
                await new Promise((r) => setTimeout(r, 80));
            }
            expect(initialQueueStatus).toBe('1');

            // Закрываем клиентскую часть покупателя перед монтированием клиента второго юзера в том же процессе
            flow.chatWrapper.unmount();
            flow.chatsWrapper.unmount();
            flow.restoreAxios();
            flow = null;
            disconnectSocket();

            // 2. Созданный второй юзер (ctx.seller) ПОПАДАЕТ В СЕТЬ (логинится и монтирует SocketManager.vue)
            const sellerAuth = await loginUser(ctx.seller.email);
            window.authUser = sellerAuth.user;
            window.apiToken = sellerAuth.token;

            const sellerPinia = createPinia();
            setActivePinia(sellerPinia);
            const sellerUserStore = useUserStore(sellerPinia);

            sellerSocketWrapper = mount(SocketManager, {
                props: { isReady: true },
                global: { plugins: [sellerPinia] },
            });

            const sellerSocket = getSocket();
            await waitMountedSocketReady(sellerSocket);

            // 3. Будим первый повтор CheckMessageDelivery в laravel-worker (без ожидания 30 сек)
            await cmdRedis.rpush('laravel_database_test7:wakeup_job', String(msgId));

            // Второй юзер в сети принимает сообщение через SocketManager.vue (блок else -> ack({ status: 2 }))
            // и server.js вызывает POST /api/ping_success -> msg_status:{msgId} становится '2'
            let deliveredStatus = null;
            const deliverDeadline = Date.now() + 6000;
            while (Date.now() < deliverDeadline) {
                deliveredStatus = await cmdRedis.get(statusKey);
                if (deliveredStatus === '2') break;
                await new Promise((r) => setTimeout(r, 100));
            }
            expect(deliveredStatus).toBe('2');
            expect(sellerUserStore.totalUnread).toBe(1);

            // 4. Будим следующий цикл CheckMessageDelivery в laravel-worker:
            // увидев status=2, воркер САМ удаляет ключ msg_status:{msgId} из Redis и удаляет задачу из таблицы jobs
            await cmdRedis.rpush('laravel_database_test7:wakeup_job', String(msgId));

            let sawJobInDb = null;
            let finalRedisStatus = '2';
            const liquidateDeadline = Date.now() + 6000;
            while (Date.now() < liquidateDeadline) {
                sawJobInDb = await cmdRedis.get(`laravel_database_test7:saw_job:${msgId}`);
                finalRedisStatus = await cmdRedis.get(statusKey);
                if (sawJobInDb === '1' && finalRedisStatus === null) {
                    break;
                }
                await new Promise((r) => setTimeout(r, 100));
            }

            expect(sawJobInDb).toBe('1');
            expect(finalRedisStatus).toBeNull();

            await cmdRedis.setex(
                'laravel_database_advert_first_msg:meta',
                60,
                JSON.stringify({
                    mode: 'test3_queue_liquidated',
                    msg_id: msgId,
                    chat_id: null,
                    listing_id: ctx.listing_id,
                    buyer_id: ctx.buyer.id,
                    seller_id: ctx.seller.id,
                    text: messageText,
                })
            );
        } finally {
            await cmdRedis.setex('laravel_database_test7:done', 10, '1');
            if (flow) {
                flow.chatWrapper.unmount();
                flow.chatsWrapper.unmount();
                flow.restoreAxios();
            }
            if (sellerSocketWrapper) {
                sellerSocketWrapper.unmount();
            }
            disconnectSocket();
            await cmdRedis.quit();
        }
    });
});
