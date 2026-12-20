import { describe, it, expect } from 'vitest';
import Redis from 'ioredis';

import {
    REDIS_PORT,
    loadAdvertFirstMsgContext,
    loginUserWithCookies,
} from './helpers/vitestChatHelper.js';
import { openAdvertAndSendFirstMessage } from './helpers/advertFirstMsgFlow.js';

describe('advert_first_message — Тест 2: автоматический старт очереди доставки при тех же условиях', () => {
    it('после отправки первого сообщения с /advert/76 оффлайн-юзеру (которого нет в списке чатов и нет в сети) запускает очередь CheckMessageDelivery', async () => {
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });
        const ctx = await loadAdvertFirstMsgContext(cmdRedis);

        // Логиним только покупателя — второй юзер (ctx.seller) не в сети (комната user_room_{sellerId} пуста)
        const buyerAuth = await loginUserWithCookies(ctx.buyer.email);

        let flow = null;
        const messageText = `Первое сообщение по объявлению #${ctx.listing_id} (Тест 2: запуск очереди)`;

        try {
            flow = await openAdvertAndSendFirstMessage({
                buyerAuth,
                seller: ctx.seller,
                listingId: ctx.listing_id,
                messageText,
            });

            const statusKey = `laravel_database_msg_status:${flow.msgId}`;

            // Дожидаемся, пока server.js увидит оффлайн получателя и дёрнет POST /api/ping (forceQueue)
            let redisQueueStatus = null;
            const queueDeadline = Date.now() + 5000;
            while (Date.now() < queueDeadline) {
                redisQueueStatus = await cmdRedis.get(statusKey);
                if (redisQueueStatus === '1') break;
                await new Promise((r) => setTimeout(r, 80));
            }

            expect(redisQueueStatus).toBe('1');

            // Передаём метаданные в PHP-тест для проверки наличия задачи CheckMessageDelivery в таблице jobs и очистки
            await cmdRedis.setex(
                'laravel_database_advert_first_msg:meta',
                60,
                JSON.stringify({
                    mode: 'test2_queue_started',
                    msg_id: flow.msgId,
                    uuid: flow.msgUuid,
                    chat_id: flow.chatId,
                    listing_id: ctx.listing_id,
                    buyer_id: ctx.buyer.id,
                    seller_id: ctx.seller.id,
                    text: messageText,
                })
            );
        } finally {
            if (flow) {
                flow.chatWrapper.unmount();
                flow.chatsWrapper.unmount();
                flow.restoreAxios();
            }
            await cmdRedis.quit();
        }
    });
});
