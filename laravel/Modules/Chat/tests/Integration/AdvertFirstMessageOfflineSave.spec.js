import { describe, it, expect } from 'vitest';
import Redis from 'ioredis';

import {
    REDIS_PORT,
    loadAdvertFirstMsgContext,
    loginUserWithCookies,
} from './helpers/vitestChatHelper.js';
import { openAdvertAndSendFirstMessage } from './helpers/advertFirstMsgFlow.js';

describe('advert_first_message — Тест 1: отправка первого сообщения с /advert/76 оффлайн-юзеру и запись в БД', () => {
    it('после клика «Сообщение» на /advert/76 открывает чат с юзером (которого нет в списке чатов и в сети), отправляет первое сообщение и сохраняет его в БД', async () => {
        const cmdRedis = new Redis({ host: 'redis', port: REDIS_PORT });
        const ctx = await loadAdvertFirstMsgContext(cmdRedis);

        // Логиним только покупателя — второй созданный юзер (ctx.seller) вообще НЕ в сети
        const buyerAuth = await loginUserWithCookies(ctx.buyer.email);

        let flow = null;
        const messageText = `Первое сообщение по объявлению #${ctx.listing_id} (Тест 1: запись в БД оффлайн)`;

        try {
            flow = await openAdvertAndSendFirstMessage({
                buyerAuth,
                seller: ctx.seller,
                listingId: ctx.listing_id,
                messageText,
            });

            // После отправки первого сообщения собеседник появился в списке чатов с новым chat_id
            const addedToUsersList = flow.userStore.users.some(
                (u) => Number(u.id) === Number(ctx.seller.id) && Number(u.chat_id) === flow.chatId
            );
            expect(addedToUsersList).toBe(true);

            // Передаём метаданные для PHP-проверки реальной записи в таблицах chats и messages и отката БД
            await cmdRedis.setex(
                'laravel_database_advert_first_msg:meta',
                60,
                JSON.stringify({
                    mode: 'test1_saved',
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
