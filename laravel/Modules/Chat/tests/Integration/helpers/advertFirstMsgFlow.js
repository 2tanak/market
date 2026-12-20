import { expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';

import Chats from '@chat/components/Chats.vue';
import Chat from '@chat/components/Chat.vue';
import useUserStore from '@chat/stores/userStore';
import useMessagesStore from '@chat/stores/MessagesStore';
import {
    API_URL,
    REFERER_URL,
    nodeHttp,
    configureGlobalAxios,
} from './vitestChatHelper.js';

/**
 * Имитирует реальный путь покупателя:
 * 1) Открывает публичную страницу /advert/{listingId}
 * 2) Находит кнопку «Сообщение» (.seller-contact-card__btn-msg) и проверяет ссылку /chat/{sellerId}?listing_id={listingId}
 * 3) Переходит по ссылке чата, получает из HTML переданного второго юзера (:user_partner без chat_id)
 * 4) Монтирует Chats.vue + Chat.vue, проверяет что второго юзера нет в списке чатов, и отправляет первое сообщение
 */
const stripExternalAssets = (html) =>
    String(html)
        .replace(/<head[\s\S]*?<\/head>/gi, '')
        .replace(/<script[\s\S]*?<\/script>/gi, '')
        .replace(/<link\b[^>]*>/gi, '');

export async function openAdvertAndSendFirstMessage({ buyerAuth, seller, listingId, messageText }) {
    // 1. Открываем публичную страницу объявления (например, /advert/76)
    const advertRes = await nodeHttp.get(`${API_URL}/advert/${listingId}`, {
        headers: {
            Referer: REFERER_URL,
            Cookie: buyerAuth.cookieHeader,
        },
    });
    expect(advertRes.status).toBe(200);

    const advertDoc = new DOMParser().parseFromString(stripExternalAssets(advertRes.data), 'text/html');
    const writeBtn = advertDoc.querySelector('.seller-contact-card__btn-msg');
    expect(writeBtn).not.toBeNull();

    const parsedHref = new URL(writeBtn.getAttribute('href'), REFERER_URL);
    expect(parsedHref.pathname).toBe(`/chat/${seller.id}`);
    expect(parsedHref.searchParams.get('listing_id')).toBe(String(listingId));

    // 2. Переходим по кнопке «Сообщение» -> открывается страница чата с переданным юзером и listing_id
    const chatPageRes = await nodeHttp.get(`${API_URL}${parsedHref.pathname}${parsedHref.search}`, {
        headers: {
            Referer: REFERER_URL,
            Cookie: buyerAuth.cookieHeader,
        },
    });
    expect(chatPageRes.status).toBe(200);

    const chatDoc = new DOMParser().parseFromString(stripExternalAssets(chatPageRes.data), 'text/html');
    const chatsTag = chatDoc.querySelector('chats');
    expect(chatsTag).not.toBeNull();

    const rawUserPartnerAttr = chatsTag.getAttribute(':user_partner');
    expect(rawUserPartnerAttr).toBeTruthy();

    const passedUserPartner = JSON.parse(rawUserPartnerAttr);
    expect(Number(passedUserPartner.id)).toBe(Number(seller.id));
    expect(passedUserPartner.chat_id).toBeUndefined();

    // 3. Выставляем URL с ?listing_id=... и монтируем реальные компоненты Chats.vue и Chat.vue
    window.history.replaceState({}, '', `${parsedHref.pathname}${parsedHref.search}`);
    window.authUser = buyerAuth.user;
    window.apiToken = buyerAuth.token;
    const restoreAxios = configureGlobalAxios(buyerAuth.token);

    const pinia = createPinia();
    setActivePinia(pinia);
    const userStore = useUserStore(pinia);
    const messagesStore = useMessagesStore(pinia);

    const chatsWrapper = mount(Chats, {
        props: { user_partner: passedUserPartner },
        global: {
            plugins: [pinia],
            mocks: {
                $router: { push: () => {} },
            },
        },
    });

    const chatWrapper = mount(Chat, {
        global: {
            plugins: [pinia],
        },
    });

    // Дожидаемся завершения загрузки списка чатов (/api/users) в Chats.vue
    const usersLoadDeadline = Date.now() + 4000;
    while (userStore.loading && Date.now() < usersLoadDeadline) {
        await new Promise((r) => setTimeout(r, 50));
    }

    // Убеждаемся, что второго юзера действительно НЕТ в списке чатов, а в окне чата передан он сам + listing_id (без chat_id)
    const existsInChatListBefore = userStore.users.some((u) => Number(u.id) === Number(seller.id));
    expect(existsInChatListBefore).toBe(false);
    expect(Number(userStore.user_partner?.id)).toBe(Number(seller.id));
    expect(Number(userStore.user_partner?.listing_id)).toBe(Number(listingId));
    expect(userStore.user_partner?.chat_id).toBeUndefined();

    // 4. Отправляем первое сообщение через интерфейс Chat.vue (пока второй юзер НЕ в сети)
    const textarea = chatWrapper.find('textarea.chat-textarea');
    const sendBtn = chatWrapper.find('button.send-btn');
    expect(textarea.exists()).toBe(true);
    expect(sendBtn.exists()).toBe(true);

    await textarea.setValue(messageText);
    await sendBtn.trigger('click');

    // Дожидаемся ответа POST /api/message и синхронизации созданного chat_id и server_id
    let sentMsg = null;
    const sendDeadline = Date.now() + 5000;
    while (Date.now() < sendDeadline) {
        sentMsg = messagesStore.selectedMessages.find(
            (m) => m.text === messageText && Number(m.server_id) > 0
        );
        if (sentMsg && Number(userStore.user_partner?.chat_id) > 0 && !sendBtn.classes('is-sending')) {
            break;
        }
        await new Promise((r) => setTimeout(r, 60));
    }

    expect(sentMsg).toBeTruthy();
    expect(Number(sentMsg.server_id)).toBeGreaterThan(0);
    expect(Number(userStore.user_partner?.chat_id)).toBeGreaterThan(0);

    return {
        msgId: Number(sentMsg.server_id),
        msgUuid: sentMsg.uuid,
        chatId: Number(userStore.user_partner.chat_id),
        chatsWrapper,
        chatWrapper,
        restoreAxios,
        userStore,
        messagesStore,
    };
}
