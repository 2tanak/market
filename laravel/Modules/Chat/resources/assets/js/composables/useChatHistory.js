import { ref, computed, toRaw } from 'vue';
import useUserStore from '@chat/stores/userStore';
import useMessagesStore from '@chat/stores/MessagesStore';
import { uniqueArray } from '@chat/utils/unigueArray';
import {
  fetchAndSyncMessagesFlow,
  loadMoreFlow,
} from '../core/flows/historyFlow.js';

export function useChatHistory() {
  const userStore = useUserStore();
  const messagesStore = useMessagesStore();

  const loadPartition = ref(false);
  let currentPage = 1;

  const user_partner = computed(() => userStore?.user_partner);
  const messages = computed(() => messagesStore?.selectedMessages || []);
  const hasMore = computed(() => Boolean(messagesStore?.hasMore));
  const loading = computed(() => Boolean(messagesStore?.loading));

  const resetHistory = () => {
    loadPartition.value = false;
    currentPage = 1;
  };

  const fetchAndSyncMessages = async () => {
    currentPage = 1;
    await fetchAndSyncMessagesFlow({
      chat_id: user_partner.value?.chat_id,
      currentPage,
      getCurrentChatId: () => user_partner.value?.chat_id,
      fetchMessages: (params) => messagesStore.fetchMessages(params),
      setMessages: (data) => messagesStore.setMessages(data),
    });
  };

  const loadMore = async () => {
    if (!hasMore.value || loadPartition.value) {
      return;
    }

    const plainMessages = toRaw(messages.value).map((m) => toRaw(m));

    await loadMoreFlow({
      chat_id: user_partner.value?.chat_id,
      hasMore: hasMore.value,
      loadPartition: loadPartition.value,
      messages: plainMessages,
      getCurrentChatId: () => user_partner.value?.chat_id,
      setLoadPartition: (val) => {
        loadPartition.value = val;
      },
      fetchMessages: (params) => messagesStore.fetchMessages(params),
      uniqueArray,
      setMessages: (merged) => messagesStore.setMessages(merged),
    });
  };

  return {
    messages,
    loading,
    loadPartition,
    fetchAndSyncMessages,
    loadMore,
    resetHistory,
  };
}
