import { onUnmounted } from 'vue';
import axios from 'axios';
import useMessagesStore from '@chat/stores/MessagesStore';
import useUserStore from '@chat/stores/userStore';
import { markChatAsReadFlow } from '../core/flows/readFlow.js';

export function useReadMessages({ delay = 600 } = {}) {
  const messagesStore = useMessagesStore();
  const userStore = useUserStore();
  let timer = null;

  const clearReadTimer = () => {
    if (timer) {
      clearTimeout(timer);
      timer = null;
    }
  };

  const startReadTimer = () => {
    clearReadTimer();

    const partner = userStore.user_partner;
    const unreadCount = Number(partner?.unread_count || 0);
    const partnerId = partner?.id;
    const targetChatId = partner?.chat_id;

    if (unreadCount > 0 && partnerId && targetChatId) {
      timer = setTimeout(() => {
        if (userStore.user_partner?.chat_id !== targetChatId) {
          return;
        }

        markChatAsReadFlow({
          messages: messagesStore.selectedMessages || [],
          partnerId,
          chatId: targetChatId,
          http: axios,
          onSuccess: ({ ids }) => {
            console.log(`Чат с ${partnerId} помечен как прочитанный ${ids}`);
            userStore.resetUnread(targetChatId);
          },
        });
      }, delay);
    }
  };

  onUnmounted(clearReadTimer);

  return { startReadTimer, clearReadTimer };
}
